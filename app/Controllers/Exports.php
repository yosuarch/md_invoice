<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exports\ValueFormatter;
use App\Libraries\Export\CsvWriter;
use App\Libraries\Export\XlsxWriter;
use App\Models\ExportTemplateModel;
use App\Services\ExportService;
use App\Services\ValidationFailed;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Data export (permission export.use): dataset cards and templates, the builder (fields, order, filters, format,
 * mode), live preview, download and saved templates. The builder state lives in the query string (GET), so the
 * download is a plain GET link like the combined order report (CSRF tokens regenerate per POST) and errors return
 * to the same builder state.
 */
class Exports extends BaseController
{
    /**
     * Dataset cards and the templates the user may use.
     *
     * @return string
     */
    public function index(): string
    {
        $service = $this->service();
        $groups  = $service->groups();
        $keys    = array_map(static fn ($d): string => $d->key(), array_merge(...array_values($groups ?: [[]])));
        $titles  = [];

        foreach ($groups as $datasets) {
            foreach ($datasets as $dataset) {
                $titles[$dataset->key()] = $dataset->title();
            }
        }

        return view('exports/index', [
            'groups'    => $groups,
            'templates' => (new ExportTemplateModel())->visibleTo($this->userId(), $keys),
            'titles'    => $titles,
            'userId'    => $this->userId(),
            'isAdmin'   => user_can('users.manage'),
        ]);
    }

    /**
     * Builder for one dataset (?dataset=key), a saved template (?template=id) or a posted-back state.
     *
     * @return string|RedirectResponse
     */
    public function builder(): RedirectResponse|string
    {
        $service  = $this->service();
        $template = null;
        $notice   = null;
        $state    = $this->stateFromQuery();

        if (($templateId = (int) $this->request->getGet('template')) > 0) {
            $template = $this->visibleTemplate($templateId);
            $state    = [
                'dataset' => $template['dataset'],
                'fields'  => $template['fields'],
                'filters' => $template['filters'],
                'mode'    => $template['mode'],
                'format'  => $template['format'],
            ];
        }

        $dataset = $service->dataset((string) $state['dataset']);

        if ($dataset === null) {
            return redirect()->to('exports')->with('error', lang('Exports.errDataset'));
        }

        $allowed = $service->fields($dataset);
        $fields  = array_values(array_filter($state['fields'], static fn ($key): bool => is_string($key) && isset($allowed[$key])));
        $filters = array_filter($state['filters'], static fn ($f, $key): bool => isset($allowed[$key]) && $allowed[$key]['filter'] && is_array($f), ARRAY_FILTER_USE_BOTH);

        if ($template !== null && (count($fields) < count($state['fields']) || count($filters) < count($state['filters']))) {
            $notice = lang('Exports.fieldsDropped');
        }

        if ($fields === [] && $template === null && $this->request->getGet('fields') === null) {
            $fields = array_values(array_filter($dataset->defaultFields(), static fn (string $key): bool => isset($allowed[$key])));
        }

        return view('exports/builder', [
            'dataset'   => $dataset,
            'groups'    => $service->fieldGroups($dataset),
            'selected'  => $fields,
            'filters'   => $filters,
            'mode'      => $state['mode'] === ValueFormatter::RAW && $service->canRaw() ? ValueFormatter::RAW : ValueFormatter::READABLE,
            'format'    => in_array($state['format'], ExportService::FORMATS, true) ? $state['format'] : 'xlsx',
            'canRaw'    => $service->canRaw(),
            'template'  => $template,
            'canEdit'   => $template !== null && $this->canEditTemplate($template),
            'notice'    => $notice,
        ]);
    }

    /**
     * Live preview (read-only, outside the CSRF check like api/calc/*): JSON {html, count} or {error}.
     *
     * @return ResponseInterface
     */
    public function preview(): ResponseInterface
    {
        $service = $this->service();

        try {
            $spec    = $service->validate($this->stateFromPost());
            $preview = $service->preview($spec);

            return $this->response->setJSON([
                'html'  => view('exports/_preview', $preview + ['tooMany' => $preview['count'] > config('Exports')->maxRows]),
                'count' => $preview['count'],
            ]);
        } catch (ValidationFailed $e) {
            return $this->response->setJSON(['error' => implode(' ', $e->errors)]);
        } catch (Throwable $e) {
            log_message('error', 'Export preview failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['error' => lang('App.somethingWrong')]);
        }
    }

    /**
     * Download the export (GET with the builder state, like the combined order report).
     *
     * @return ResponseInterface|RedirectResponse
     */
    public function run(): RedirectResponse|ResponseInterface
    {
        $service = $this->service();
        $back    = 'exports/new?' . http_build_query($this->stateFromQuery());

        try {
            $spec = $service->validate($this->stateFromQuery());
        } catch (ValidationFailed $e) {
            return redirect()->to($back)->with('errors', $e->errors);
        }

        $dir = WRITEPATH . 'cache/';
        $tmp = $dir . 'export-' . bin2hex(random_bytes(8)) . '.' . $spec['format'];

        try {
            $writer = $spec['format'] === 'xlsx'
                ? new XlsxWriter($tmp, $service->dataset($spec['dataset'])->title())
                : new CsvWriter($tmp);
            $service->write($spec, $writer);
        } catch (\RuntimeException $e) {
            @unlink($tmp);
            @unlink($tmp . '.sheet.xml');

            return redirect()->to($back)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            @unlink($tmp);
            @unlink($tmp . '.sheet.xml');

            log_message('error', 'Export failed: {message} in {file}:{line}', ['message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);

            return redirect()->to($back)->with('error', lang('App.somethingWrong'));
        }

        register_shutdown_function(static function () use ($tmp): void {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        });

        return $this->response->download($tmp, null)
            ->setFileName(ExportService::fileName($spec))
            ->setContentType($writer->contentType());
    }

    /**
     * Save the builder state as a new template, or update one (id).
     *
     * @param int|null $id Template id.
     *
     * @return RedirectResponse
     */
    public function saveTemplate(?int $id = null): RedirectResponse
    {
        $model = new ExportTemplateModel();
        $row   = null;

        if ($id !== null) {
            $row = $this->visibleTemplate($id);

            if (! $this->canEditTemplate($row)) {
                throw PageNotFoundException::forPageNotFound();
            }
        }

        parse_str((string) $this->request->getPost('state'), $state);
        $name = trim((string) $this->request->getPost('name'));

        try {
            $spec = $this->service()->validate($this->normaliseState($state));
        } catch (ValidationFailed $e) {
            return redirect()->back()->with('errors', $e->errors);
        }

        $data = [
            'name'      => $name !== '' ? $name : ($row['name'] ?? ''),
            'dataset'   => $spec['dataset'],
            'fields'    => json_encode($spec['fields']),
            'filters'   => $spec['filters'] === [] ? null : json_encode($spec['filters'], JSON_UNESCAPED_UNICODE),
            'format'    => $spec['format'],
            'mode'      => $spec['mode'],
            'is_shared' => $this->request->getPost('is_shared') === '1' ? 1 : 0,
        ];

        try {
            if ($row === null) {
                $id = $model->insert($data + ['created_by' => $this->userId()]);
            } else {
                $model->update($id, ['id' => $id] + $data);
            }
        } catch (Throwable $e) {
            return $this->failed($e, 'Save export template');
        }

        if ($model->errors() !== []) {
            return redirect()->back()->with('errors', $model->errors());
        }

        return redirect()->to('exports/new?template=' . (int) $id)->with('message', lang('Exports.templateSaved'));
    }

    /**
     * Delete a template (creator or app administrator).
     *
     * @param int $id Template id.
     *
     * @return RedirectResponse
     */
    public function deleteTemplate(int $id): RedirectResponse
    {
        $row = $this->visibleTemplate($id);

        if (! $this->canEditTemplate($row)) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            (new ExportTemplateModel())->delete($id);
        } catch (Throwable $e) {
            return $this->failed($e, 'Delete export template');
        }

        return redirect()->to('exports')->with('message', lang('Exports.templateDeleted'));
    }

    /**
     * Export service of the logged-in user.
     *
     * @return ExportService
     */
    private function service(): ExportService
    {
        static $service = null;

        return $service ??= ExportService::forCurrentUser($this->scope());
    }

    /**
     * Builder state from the query string.
     *
     * @return array{dataset: string, fields: list<mixed>, filters: array<string, mixed>, mode: string, format: string}
     */
    private function stateFromQuery(): array
    {
        return $this->normaliseState((array) $this->request->getGet());
    }

    /**
     * Builder state from the posted preview form.
     *
     * @return array{dataset: string, fields: list<mixed>, filters: array<string, mixed>, mode: string, format: string}
     */
    private function stateFromPost(): array
    {
        return $this->normaliseState((array) $this->request->getPost());
    }

    /**
     * Builder state with every key present.
     *
     * @param array<string, mixed> $input Query or post array.
     *
     * @return array{dataset: string, fields: list<mixed>, filters: array<string, mixed>, mode: string, format: string}
     */
    private function normaliseState(array $input): array
    {
        return [
            'dataset' => (string) ($input['dataset'] ?? ''),
            'fields'  => array_values((array) ($input['fields'] ?? [])),
            'filters' => (array) ($input['filters'] ?? []),
            'mode'    => (string) ($input['mode'] ?? ValueFormatter::READABLE),
            'format'  => (string) ($input['format'] ?? 'xlsx'),
        ];
    }

    /**
     * Decoded template the user may use (own or shared, dataset available), else 404.
     *
     * @param int $id Template id.
     *
     * @return array<string, mixed>
     */
    private function visibleTemplate(int $id): array
    {
        $row = (new ExportTemplateModel())->find($id);

        if (! is_array($row) || ((int) $row['created_by'] !== $this->userId() && (int) $row['is_shared'] !== 1)
            || $this->service()->dataset((string) $row['dataset']) === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return ExportTemplateModel::decode($row);
    }

    /**
     * Whether the user may change or delete a template.
     *
     * @param array<string, mixed> $row Template.
     *
     * @return bool
     */
    private function canEditTemplate(array $row): bool
    {
        return (int) $row['created_by'] === $this->userId() || user_can('users.manage');
    }
}
