<?php

declare(strict_types=1);

namespace App\Exports;

/**
 * Turns a stored value into an export cell (pure apart from the language helpers).
 *
 * Modes: readable (screen language labels, upper-case names, d/m/Y dates) or raw (values as stored: codes,
 * lower-case names, ISO dates, dot decimals). Targets:
 * - csv:  strings; readable numbers with a decimal comma and no thousands separator (Excel with Indonesian settings)
 * - xlsx: numbers as dot-decimal strings and dates as ISO strings (XlsxWriter writes them as typed cells)
 * - html: preview strings; readable numbers as 1.234,56
 */
final class ValueFormatter
{
    public const READABLE = 'readable';
    public const RAW      = 'raw';

    public const NUMERIC = ['money', 'qty', 'price', 'rate', 'int'];

    /**
     * Minimum decimals kept per numeric type (trailing zeros beyond them are trimmed).
     */
    private const MIN_DECIMALS = ['money' => 2, 'price' => 2, 'qty' => 0, 'rate' => 0, 'int' => 0];

    /**
     * Format one value.
     *
     * @param string $type   Field type (Dataset).
     * @param mixed  $value  Value from the database (string|int|null).
     * @param string $mode   self::READABLE or self::RAW.
     * @param string $target csv, xlsx or html.
     *
     * @return string
     */
    public static function format(string $type, mixed $value, string $mode, string $target): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $value = (string) $value;

        if (in_array($type, self::NUMERIC, true)) {
            return self::number($type, $value, $mode, $target);
        }

        if ($type === 'date' || $type === 'datetime') {
            return self::date($type, $value, $mode, $target);
        }

        if ($mode === self::RAW) {
            return $value;
        }

        return match (true) {
            $type === 'name'                => up($value),
            $type === 'bool'                => $value === '1' ? lang('App.yes') : lang('App.no'),
            $type === 'itemType'            => item_type_label($value),
            str_starts_with($type, 'code:') => code_label(substr($type, 5), $value),
            default                         => $value,
        };
    }

    /**
     * Decimal string without superfluous trailing zeros ("10.000" → "10", "1.50" → "1.50" for money).
     *
     * @param string $value       Decimal string with a dot.
     * @param int    $minDecimals Decimals always kept.
     *
     * @return string
     */
    public static function trimDecimal(string $value, int $minDecimals): string
    {
        if (! is_numeric($value)) {
            return $value;
        }

        $value = (string) $value;

        if (! str_contains($value, '.')) {
            return $minDecimals > 0 ? $value . '.' . str_repeat('0', $minDecimals) : $value;
        }

        [$int, $dec] = explode('.', $value, 2);
        $dec         = rtrim($dec, '0');
        $dec         = str_pad($dec, $minDecimals, '0');

        return $dec === '' ? $int : $int . '.' . $dec;
    }

    /**
     * Numeric cell.
     *
     * @param string $type   Numeric type.
     * @param string $value  Stored value.
     * @param string $mode   Mode.
     * @param string $target Target.
     *
     * @return string
     */
    private static function number(string $type, string $value, string $mode, string $target): string
    {
        if (! is_numeric($value)) {
            return $value;
        }

        if ($type === 'int') {
            $value = (string) (int) $value;
        } else {
            $value = self::trimDecimal($value, self::MIN_DECIMALS[$type]);
        }

        if ($mode === self::RAW || $target === 'xlsx') {
            return $value;
        }

        if ($target === 'csv') {
            return str_replace('.', ',', $value);
        }

        $decimals = str_contains($value, '.') ? strlen(substr($value, strpos($value, '.') + 1)) : 0;

        // number_format on the integer part only, so long decimals never pass through a float.
        [$int, $dec] = array_pad(explode('.', $value, 2), 2, '');
        $negative    = str_starts_with($int, '-');
        $int         = ltrim($int, '-');
        $grouped     = ltrim(strrev(implode('.', str_split(strrev($int), 3))), '.');

        return ($negative ? '-' : '') . $grouped . ($decimals > 0 ? ',' . $dec : '');
    }

    /**
     * Date / datetime cell.
     *
     * @param string $type   date or datetime.
     * @param string $value  Stored value (Y-m-d or Y-m-d H:i:s).
     * @param string $mode   Mode.
     * @param string $target Target.
     *
     * @return string
     */
    private static function date(string $type, string $value, string $mode, string $target): string
    {
        if ($mode === self::RAW || $target === 'xlsx') {
            return $value;
        }

        $time = strtotime($value);

        if ($time === false) {
            return $value;
        }

        return date($type === 'date' ? 'd/m/Y' : 'd/m/Y H:i', $time);
    }
}
