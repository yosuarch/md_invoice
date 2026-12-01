<?php

declare(strict_types=1);

namespace App\Services;

use App\Exports\Dataset;
use App\Exports\ValueFormatter;
use App\Libraries\Export\ExportWriter;
use Config\Exports as ExportsConfig;
use RuntimeException;

/**
 * Data export: which datasets / fields a user may export, validation of a request (fields, filters, mode, format),
 * the SQL (only the joins the chosen fields need, record scope, soft deletes, bound filter values), preview,
 * streaming into a writer and the audit row.
 *
 * A request ("spec") is: ['dataset' => key, 'fields' => list of field keys (in column order),
 * 'filters' => [field key => {from, to} | {min, max} | {in: [...]} | {is: '1'|'0'} | {q: text}],
 * 'mode' => readable|raw, 'format' => csv|xlsx].
 */
class ExportService
{
    public const FORMATS = ['csv', 'xlsx'];

    private ExportsConfig $config;

    /**
     * @var \Closure(string): bool
     */
    private \Closure $can;

    /**
     * @var array<string, Dataset>|null
     */
    private ?array $available = null;

    /**
     * @param callable(string): bool $can    Permission check of the exporting user.
     * @param AccessScope            $scope  Record scope of the exporting user.
     * @param ExportsConfig|null     $config Settings (default config('Exports')).
     */
    public function __construct(callable $can, private readonly AccessScope $scope, ?ExportsConfig $config = null)
    {
        $this->can    = \Closure::fromCallable($can);
        $this->config = $config ?? config('Exports');
    }

    /**
     * Service for the logged-in user.
     *
     * @param AccessScope|null $scope Scope (default: new AccessScope for the current user).
     *
     * @return self
     */
    public static function forCurrentUser(?AccessScope $scope = null): self
    {
        $user = auth()->user();

        return new self(static fn (string $permission): bool => $user !== null && $user->can($permission), $scope ?? new AccessScope());
    }

    /**
     * Datasets the user may export, grouped like Config\Exports::$groups (empty groups left out).
     *
     * @return array<string, list<Dataset>>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->config->groups as $group => $classes) {
            foreach ($classes as $class) {
                $dataset = $this->available()[(new $class())->key()] ?? null;

                if ($dataset !== null) {
                    $groups[$group][] = $dataset;
                }
            }
        }

        return $groups;
    }

    /**
     * A dataset the user may export, or null.
     *
     * @param string $key Dataset key.
     *
     * @return Dataset|null
     */
    public function dataset(string $key): ?Dataset
    {
        return $this->available()[$key] ?? null;
    }

    /**
     * Whether the user may export raw values (migration / archive mode).
     *
     * @return bool
     */
    public function canRaw(): bool
    {
        return ($this->can)('export.raw');
    }

    /**
     * Fields of a dataset the user may see (field permission and the permissions of its relation chain).
     *
     * @param Dataset $dataset Dataset.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fields(Dataset $dataset): array
    {
        $relations = $dataset->relations();

        return array_filter($dataset->fields(), function (array $field) use ($relations): bool {
            if ($field['perm'] !== null && ! ($this->can)($field['perm'])) {
                return false;
            }

            for ($rel = $field['rel']; $rel !== null; $rel = $relations[$rel]['parent']) {
                if ($relations[$rel]['perm'] !== null && ! ($this->can)($relations[$rel]['perm'])) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Fields grouped by relation for the builder (base fields first, then relations in declaration order).
     *
     * @param Dataset $dataset Dataset.
     *
     * @return array<string, list<array<string, mixed>>> relation key ('' = base) => fields
     */
    public function fieldGroups(Dataset $dataset): array
    {
        $groups = ['' => []];

        foreach (array_keys($dataset->relations()) as $rel) {
            $groups[$rel] = [];
        }

        foreach ($this->fields($dataset) as $field) {
            $groups[$field['rel'] ?? ''][] = $field;
        }

        return array_filter($groups);
    }

    /**
     * Validate and normalise a request. Unknown or forbidden fields and filters are errors, never ignored.
     *
     * @param array<string, mixed> $input Posted request (dataset, fields, filters, mode, format).
     *
     * @return array{dataset: string, fields: list<string>, filters: array<string, array<string, mixed>>, mode: string, format: string}
     *
     * @throws ValidationFailed
     */
    public function validate(array $input): array
    {
        $dataset = $this->dataset((string) ($input['dataset'] ?? ''));

        if ($dataset === null) {
            throw new ValidationFailed(['dataset' => lang('Exports.errDataset')]);
        }

        $allowed = $this->fields($dataset);
        $errors  = [];
        $fields  = array_values(array_unique(array_map('strval', array_filter((array) ($input['fields'] ?? []), 'is_scalar'))));

        if ($fields === []) {
            $errors['fields'] = lang('Exports.errNoFields');
        }

        foreach ($fields as $key) {
            if (! isset($allowed[$key])) {
                $errors['fields'] = lang('Exports.errField', [$key]);
            }
        }

        $filters = [];

        foreach ((array) ($input['filters'] ?? []) as $key => $raw) {
            $key = (string) $key;

            if (! is_array($raw)) {
                continue;
            }

            if (! isset($allowed[$key]) || ! $allowed[$key]['filter']) {
                $errors['filters'] = lang('Exports.errFilter', [$key]);

                continue;
            }

            $filter = self::normaliseFilter($allowed[$key], $raw);

            if ($filter === false) {
                $errors['filters'] = lang('Exports.errFilterValue', [$dataset->header($key)]);
            } elseif ($filter !== null) {
                $filters[$key] = $filter;
            }
        }

        $mode = ($input['mode'] ?? ValueFormatter::READABLE) === ValueFormatter::RAW ? ValueFormatter::RAW : ValueFormatter::READABLE;

        if ($mode === ValueFormatter::RAW && ! $this->canRaw()) {
            $errors['mode'] = lang('Exports.errRaw');
        }

        $format = in_array($input['format'] ?? 'csv', self::FORMATS, true) ? (string) ($input['format'] ?? 'csv') : 'csv';

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }

        return ['dataset' => $dataset->key(), 'fields' => $fields, 'filters' => $filters, 'mode' => $mode, 'format' => $format];
    }

    /**
     * Filter of one field in its normal form; null = empty (ignored), false = invalid.
     *
     * @param array<string, mixed> $field Field definition.
     * @param array<string, mixed> $raw   Posted filter.
     *
     * @return array<string, mixed>|false|null
     */
    public static function normaliseFilter(array $field, array $raw): array|false|null
    {
        $type = $field['type'];

        if ($type === 'date' || $type === 'datetime') {
            $range = [];

            foreach (['from', 'to'] as $end) {
                $value = trim((string) ($raw[$end] ?? ''));

                if ($value === '') {
                    continue;
                }

                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

                if ($date === false || $date->format('Y-m-d') !== $value) {
                    return false;
                }

                $range[$end] = $value;
            }

            if (isset($range['from'], $range['to']) && $range['from'] > $range['to']) {
                [$range['from'], $range['to']] = [$range['to'], $range['from']];
            }

            return $range === [] ? null : $range;
        }

        if (in_array($type, ValueFormatter::NUMERIC, true)) {
            $range = [];

            foreach (['min', 'max'] as $end) {
                $value = str_replace(',', '.', trim((string) ($raw[$end] ?? '')));

                if ($value === '') {
                    continue;
                }

                if (! is_numeric($value)) {
                    return false;
                }

                $range[$end] = $value;
            }

            return $range === [] ? null : $range;
        }

        if ($type === 'bool') {
            $value = (string) ($raw['is'] ?? '');

            return $value === '' ? null : (in_array($value, ['1', '0'], true) ? ['is' => $value] : false);
        }

        if ($field['options'] !== []) {
            $values = array_values(array_intersect(array_map('strval', (array) ($raw['in'] ?? [])), $field['options']));

            return $values === [] ? null : ['in' => $values];
        }

        $q = trim((string) ($raw['q'] ?? ''));

        if (mb_strlen($q) > 100) {
            return false;
        }

        return $q === '' ? null : ['q' => $q];
    }

    /**
     * Relations to join for the given field keys, parents first, in declaration order.
     *
     * @param Dataset      $dataset Dataset.
     * @param list<string> $keys    Field keys (selected + filtered).
     *
     * @return list<string>
     */
    public static function joinsFor(Dataset $dataset, array $keys): array
    {
        $relations = $dataset->relations();
        $fields    = $dataset->fields();
        $needed    = [];

        foreach ($keys as $key) {
            for ($rel = $fields[$key]['rel'] ?? null; $rel !== null && ! isset($needed[$rel]); $rel = $relations[$rel]['parent']) {
                $needed[$rel] = true;
            }
        }

        return array_values(array_filter(array_keys($relations), static fn (string $rel): bool => isset($needed[$rel])));
    }

    /**
     * FROM … WHERE … part of the query and its bindings.
     *
     * @param Dataset                              $dataset Dataset.
     * @param array{fields: list<string>, filters: array<string, array<string, mixed>>} $spec Validated request.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public function body(Dataset $dataset, array $spec): array
    {
        $fields = $dataset->fields();
        $joins  = '';

        foreach (self::joinsFor($dataset, [...$spec['fields'], ...array_keys($spec['filters'])]) as $rel) {
            $joins .= ' LEFT JOIN ' . $dataset->relations()[$rel]['join'];
        }

        $where = $dataset->conditions();
        $scope = $dataset->scopeSql($this->scope);

        if ($scope !== null) {
            $where[] = $scope;
        }

        $binds = [];

        foreach ($spec['filters'] as $key => $filter) {
            [$sql, $values] = self::filterSql($fields[$key], $filter);
            $where[]        = $sql;
            $binds          = [...$binds, ...$values];
        }

        return ['FROM ' . $dataset->from() . $joins . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)), $binds];
    }

    /**
     * SQL condition of one normalised filter.
     *
     * @param array<string, mixed> $field  Field definition.
     * @param array<string, mixed> $filter Normalised filter.
     *
     * @return array{0: string, 1: list<string|int>}
     */
    public static function filterSql(array $field, array $filter): array
    {
        $expr  = '(' . $field['expr'] . ')';
        $parts = [];
        $binds = [];

        if (isset($filter['from'])) {
            $parts[] = "{$expr} >= ?";
            $binds[] = $filter['from'] . ($field['type'] === 'datetime' ? ' 00:00:00' : '');
        }

        if (isset($filter['to'])) {
            if ($field['type'] === 'datetime') {
                $parts[] = "{$expr} < ?";
                $binds[] = date('Y-m-d', strtotime($filter['to'] . ' +1 day')) . ' 00:00:00';
            } else {
                $parts[] = "{$expr} <= ?";
                $binds[] = $filter['to'];
            }
        }

        if (isset($filter['min'])) {
            $parts[] = "{$expr} >= ?";
            $binds[] = $filter['min'];
        }

        if (isset($filter['max'])) {
            $parts[] = "{$expr} <= ?";
            $binds[] = $filter['max'];
        }

        if (isset($filter['is'])) {
            $parts[] = "COALESCE({$expr}, 0) = ?";
            $binds[] = (int) $filter['is'];
        }

        if (isset($filter['in'])) {
            $parts[] = "{$expr} IN (" . implode(', ', array_fill(0, count($filter['in']), '?')) . ')';
            $binds   = [...$binds, ...$filter['in']];
        }

        if (isset($filter['q'])) {
            $parts[] = "{$expr} LIKE ? ESCAPE '!'";
            $binds[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filter['q']) . '%';
        }

        return ['(' . implode(' AND ', $parts) . ')', $binds];
    }

    /**
     * Number of rows the request matches.
     *
     * @param array<string, mixed> $spec Validated request.
     *
     * @return int
     */
    public function count(array $spec): int
    {
        $dataset        = $this->requireDataset($spec);
        [$body, $binds] = $this->body($dataset, $spec);

        return (int) (db_connect()->query('SELECT COUNT(*) AS n ' . $body, $binds)->getRowArray()['n'] ?? 0);
    }

    /**
     * First rows formatted for the preview table.
     *
     * @param array<string, mixed> $spec Validated request.
     *
     * @return array{headers: list<string>, rows: list<list<string>>, count: int}
     */
    public function preview(array $spec): array
    {
        $dataset = $this->requireDataset($spec);
        $rows    = [];

        $this->each($dataset, $spec, $this->config->previewRows, function (array $values) use (&$rows, $dataset, $spec): void {
            $rows[] = $this->formatRow($dataset, $spec, $values, 'html');
        });

        return ['headers' => $this->headers($dataset, $spec), 'rows' => $rows, 'count' => $this->count($spec)];
    }

    /**
     * Write every matching row into the writer, then log the export in audit_log.
     *
     * @param array<string, mixed> $spec   Validated request.
     * @param ExportWriter         $writer Open writer.
     *
     * @return int Rows written.
     *
     * @throws RuntimeException When the request matches more than Config\Exports::$maxRows rows.
     */
    public function write(array $spec, ExportWriter $writer): int
    {
        $dataset = $this->requireDataset($spec);
        $count   = $this->count($spec);

        if ($count > $this->config->maxRows) {
            throw new RuntimeException(lang('Exports.errTooMany', [number_format($count, 0, ',', '.'), number_format($this->config->maxRows, 0, ',', '.')]));
        }

        $types = array_map(static fn (string $key): string => $dataset->fields()[$key]['type'], $spec['fields']);
        $writer->begin($this->headers($dataset, $spec), $types);
        $written = 0;

        $this->each($dataset, $spec, null, function (array $values) use ($writer, $dataset, $spec, &$written): void {
            $writer->row($this->formatRow($dataset, $spec, $values, $writer->target()));
            $written++;
        });

        $writer->finish();
        $this->audit($spec, $written);

        return $written;
    }

    /**
     * Column headers: screen-language titles, or the field keys in raw mode.
     *
     * @param Dataset              $dataset Dataset.
     * @param array<string, mixed> $spec    Validated request.
     *
     * @return list<string>
     */
    public function headers(Dataset $dataset, array $spec): array
    {
        return array_map(
            static fn (string $key): string => $spec['mode'] === ValueFormatter::RAW ? $key : $dataset->header($key),
            $spec['fields'],
        );
    }

    /**
     * Download file name, e.g. "invoice_lines-20261201-1530.xlsx".
     *
     * @param array<string, mixed> $spec Validated request.
     *
     * @return string
     */
    public static function fileName(array $spec): string
    {
        return $spec['dataset'] . '-' . date('Ymd-Hi') . '.' . $spec['format'];
    }

    /**
     * Log the export (table_name data_export, record 0).
     *
     * @param array<string, mixed> $spec Validated request.
     * @param int                  $rows Rows written.
     *
     * @return void
     */
    private function audit(array $spec, int $rows): void
    {
        AuditLogger::log('data_export', 0, AuditLogger::CREATE, null, [
            'dataset' => $spec['dataset'],
            'fields'  => implode(',', $spec['fields']),
            'filters' => json_encode($spec['filters'], JSON_UNESCAPED_UNICODE),
            'mode'    => $spec['mode'],
            'format'  => $spec['format'],
            'rows'    => $rows,
        ]);
    }

    /**
     * Run the query in keyset pages (by b.id) and pass each row's values (in field order) to the callback.
     *
     * @param Dataset                      $dataset  Dataset.
     * @param array<string, mixed>         $spec     Validated request.
     * @param int|null                     $limit    Stop after this many rows (null = all).
     * @param callable(list<mixed>): void  $callback Row consumer.
     *
     * @return void
     */
    private function each(Dataset $dataset, array $spec, ?int $limit, callable $callback): void
    {
        $fields         = $dataset->fields();
        [$body, $binds] = $this->body($dataset, $spec);
        $select         = [];

        foreach ($spec['fields'] as $i => $key) {
            $select[] = $fields[$key]['expr'] . ' AS c' . $i;
        }

        $sql  = 'SELECT ' . implode(', ', $select) . ', b.id AS __id ' . $body
            . (str_contains($body, ' WHERE ') ? ' AND' : ' WHERE') . ' b.id > ? ORDER BY b.id LIMIT ';
        $db   = db_connect();
        $last = 0;
        $done = 0;

        do {
            $chunk = $limit === null ? $this->config->chunkSize : min($this->config->chunkSize, $limit - $done);
            $rows  = $db->query($sql . (int) $chunk, [...$binds, $last])->getResultArray();

            foreach ($rows as $row) {
                $last = (int) $row['__id'];
                unset($row['__id']);
                $callback(array_values($row));
                $done++;
            }
        } while (count($rows) === $chunk && ($limit === null || $done < $limit));
    }

    /**
     * Format one row's values.
     *
     * @param Dataset              $dataset Dataset.
     * @param array<string, mixed> $spec    Validated request.
     * @param list<mixed>          $values  Values in field order.
     * @param string               $target  csv, xlsx or html.
     *
     * @return list<string>
     */
    private function formatRow(Dataset $dataset, array $spec, array $values, string $target): array
    {
        $out = [];

        foreach ($spec['fields'] as $i => $key) {
            $out[] = ValueFormatter::format($dataset->fields()[$key]['type'], $values[$i] ?? null, $spec['mode'], $target);
        }

        return $out;
    }

    /**
     * Dataset of a validated request.
     *
     * @param array<string, mixed> $spec Validated request.
     *
     * @return Dataset
     */
    private function requireDataset(array $spec): Dataset
    {
        $dataset = $this->dataset((string) ($spec['dataset'] ?? ''));

        if ($dataset === null) {
            throw new RuntimeException(lang('Exports.errDataset'));
        }

        return $dataset;
    }

    /**
     * Datasets the user may export, by key.
     *
     * @return array<string, Dataset>
     */
    private function available(): array
    {
        if ($this->available !== null) {
            return $this->available;
        }

        $this->available = [];

        if (! ($this->can)('export.use')) {
            return $this->available;
        }

        foreach ($this->config->groups as $classes) {
            foreach ($classes as $class) {
                /** @var Dataset $dataset */
                $dataset = new $class();
                $any     = array_filter($dataset->anyOf(), $this->can);
                $all     = array_filter($dataset->allOf(), fn (string $p): bool => ! ($this->can)($p));

                if ($any === [] || $all !== [] || ($dataset->needsViewAll() && ! $this->scope->seesAll())) {
                    continue;
                }

                $this->available[$dataset->key()] = $dataset;
            }
        }

        return $this->available;
    }
}
