<?php

declare(strict_types=1);

namespace App\Libraries;

use InvalidArgumentException;

/**
 * Custom tax formula of a tax code (Settings → Lookups → Tax rates, Dolibarr-like), evaluated safely with bcmath
 * (no eval()). Grammar: numbers (decimal point), + - * /, parentheses, unary minus, and the variables
 *
 *   base  amount of the line (or tax group) excl. tax
 *   dpp   tax base: base × DPP factor of the code (rounded like the stored DPP), = base without a factor
 *   rate  rate of the code in percent (e.g. 12)
 *
 * The default (no formula) is `dpp * rate / 100`. A formula must be linear in the amount (f(0) = 0,
 * f(2x) = 2·f(x), f(3x) = 3·f(x), not negative), so a price typed incl. tax can be converted back exactly and the
 * tax per document total stays the same as the sum of its parts.
 */
final class TaxFormula
{
    public const MAX_LENGTH = 255;

    /** Variables a formula may use. */
    public const VARIABLES = ['base', 'dpp', 'rate'];

    /** Internal precision; results are rounded to 12 decimals. */
    private const SCALE = 30;

    /** @var array<string, string|null> Validation results (per request). */
    private static array $checked = [];

    /** @var array<string, array<int|string, mixed>> Parsed formulas (per request). */
    private static array $cache = [];

    /** @var list<array{0: string, 1: string}> Tokens of the formula being parsed. */
    private array $tokens = [];

    private int $pos = 0;

    /**
     * Normalise a formula as stored: trimmed, single spaces, lower case; '' → null.
     *
     * @param string|null $formula Formula typed.
     *
     * @return string|null
     */
    public static function normalize(?string $formula): ?string
    {
        $formula = strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $formula)));

        return $formula === '' ? null : $formula;
    }

    /**
     * Check a formula: syntax, known variables, uses the amount, linear and not negative.
     *
     * @param string|null $formula Formula (null / '' = valid, the default rule).
     *
     * @return string|null Error message (screen language), or null when valid.
     */
    public static function validate(?string $formula): ?string
    {
        $formula = self::normalize($formula);

        if ($formula === null) {
            return null;
        }

        $result = self::$checked[$formula] ??= self::check($formula) ?? '';

        return $result === '' ? null : $result;
    }

    /**
     * Validation of a normalised formula (uncached).
     *
     * @param string $formula Formula.
     *
     * @return string|null Error message, or null.
     */
    private static function check(string $formula): ?string
    {
        if (strlen($formula) > self::MAX_LENGTH) {
            return lang('Messages.taxFormulaLength', [self::MAX_LENGTH]);
        }

        try {
            $ast = self::parse($formula);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        if (! self::uses($ast, 'base') && ! self::uses($ast, 'dpp')) {
            return lang('Messages.taxFormulaNoAmount');
        }

        try {
            foreach (['11', '12', '0'] as $rate) {
                $zero = self::run($ast, ['base' => '0', 'dpp' => '0', 'rate' => $rate]);
                $one  = self::run($ast, ['base' => '1000000', 'dpp' => '916666.666666666667', 'rate' => $rate]);
                $two  = self::run($ast, ['base' => '2000000', 'dpp' => '1833333.333333333333', 'rate' => $rate]);
                $three = self::run($ast, ['base' => '3000000', 'dpp' => '2750000', 'rate' => $rate]);

                if (! self::close($zero, '0')
                    || ! self::close($two, bcmul($one, '2', self::SCALE))
                    || ! self::close($three, bcmul($one, '3', self::SCALE))) {
                    return lang('Messages.taxFormulaLinear');
                }

                if (bccomp($one, '0', 6) < 0) {
                    return lang('Messages.taxFormulaNegative');
                }
            }
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Evaluate a (valid) formula.
     *
     * @param string $formula Formula.
     * @param string $base    Amount excl. tax.
     * @param string $dpp     Tax base (DPP).
     * @param string $rate    Rate in percent.
     *
     * @return string Unrounded result (12 decimals).
     *
     * @throws InvalidArgumentException When the formula is invalid.
     */
    public static function evaluate(string $formula, string $base, string $dpp, string $rate): string
    {
        return bcround(self::run(self::parse((string) self::normalize($formula)), ['base' => $base, 'dpp' => $dpp, 'rate' => $rate]), 12, \RoundingMode::HalfAwayFromZero);
    }

    /**
     * Tax per 1 rupiah excl. tax (the formula is linear): used to convert prices incl. ↔ excl. tax.
     *
     * @param string   $formula Formula.
     * @param string   $rate    Rate in percent.
     * @param int|null $num     DPP factor numerator (null = no factor).
     * @param int|null $den     DPP factor denominator.
     *
     * @return string Coefficient (12 decimals).
     */
    public static function coefficient(string $formula, string $rate, ?int $num = null, ?int $den = null): string
    {
        // Evaluated on 10^6 for precision with divisions, then scaled back.
        $base = '1000000';
        $dpp  = $num !== null && $den !== null ? bcdiv(bcmul($base, (string) $num, self::SCALE), (string) $den, self::SCALE) : $base;

        return bcround(bcdiv(self::run(self::parse((string) self::normalize($formula)), ['base' => $base, 'dpp' => $dpp, 'rate' => $rate]), $base, self::SCALE), 20, \RoundingMode::HalfAwayFromZero);
    }

    /**
     * Parse a formula into a tree (cached per request).
     *
     * @param string $formula Normalised formula.
     *
     * @return array<int|string, mixed>
     *
     * @throws InvalidArgumentException Syntax error (message in the screen language).
     */
    private static function parse(string $formula): array
    {
        if (isset(self::$cache[$formula])) {
            return self::$cache[$formula];
        }

        $parser         = new self();
        $parser->tokens = self::tokenize($formula);
        $ast            = $parser->expression();

        if ($parser->pos < count($parser->tokens)) {
            throw new InvalidArgumentException(lang('Messages.taxFormulaSyntax', [$parser->tokens[$parser->pos][1]]));
        }

        return self::$cache[$formula] = $ast;
    }

    /**
     * Split a formula into tokens: [type, text] with type num, var, op, ( or ).
     *
     * @param string $formula Formula.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function tokenize(string $formula): array
    {
        $tokens = [];
        $length = strlen($formula);
        $i      = 0;

        while ($i < $length) {
            $c = $formula[$i];

            if ($c === ' ') {
                $i++;

                continue;
            }

            if (preg_match('/\G(\d+(?:\.\d+)?|\.\d+)/', $formula, $m, 0, $i) === 1) {
                $tokens[] = ['num', str_starts_with($m[1], '.') ? '0' . $m[1] : $m[1]];
                $i       += strlen($m[1]);

                continue;
            }

            if (preg_match('/\G([a-z_][a-z0-9_]*)/', $formula, $m, 0, $i) === 1) {
                if (! in_array($m[1], self::VARIABLES, true)) {
                    throw new InvalidArgumentException(lang('Messages.taxFormulaVariable', [$m[1], implode(', ', self::VARIABLES)]));
                }

                $tokens[] = ['var', $m[1]];
                $i       += strlen($m[1]);

                continue;
            }

            if (str_contains('+-*/()', $c)) {
                $tokens[] = [in_array($c, ['(', ')'], true) ? $c : 'op', $c];
                $i++;

                continue;
            }

            throw new InvalidArgumentException(lang('Messages.taxFormulaSyntax', [$c]));
        }

        if ($tokens === []) {
            throw new InvalidArgumentException(lang('Messages.taxFormulaEmpty'));
        }

        return $tokens;
    }

    /**
     * expression := term (('+' | '-') term)*
     *
     * @return array<int|string, mixed>
     */
    private function expression(): array
    {
        $node = $this->term();

        while (($t = $this->peek()) !== null && $t[0] === 'op' && in_array($t[1], ['+', '-'], true)) {
            $this->pos++;
            $node = ['op', $t[1], $node, $this->term()];
        }

        return $node;
    }

    /**
     * term := factor (('*' | '/') factor)*
     *
     * @return array<int|string, mixed>
     */
    private function term(): array
    {
        $node = $this->factor();

        while (($t = $this->peek()) !== null && $t[0] === 'op' && in_array($t[1], ['*', '/'], true)) {
            $this->pos++;
            $node = ['op', $t[1], $node, $this->factor()];
        }

        return $node;
    }

    /**
     * factor := ('+' | '-') factor | number | variable | '(' expression ')'
     *
     * @return array<int|string, mixed>
     */
    private function factor(): array
    {
        $t = $this->peek() ?? throw new InvalidArgumentException(lang('Messages.taxFormulaEnd'));
        $this->pos++;

        return match (true) {
            $t[0] === 'op' && $t[1] === '-' => ['neg', $this->factor()],
            $t[0] === 'op' && $t[1] === '+' => $this->factor(),
            $t[0] === 'num'                 => ['num', $t[1]],
            $t[0] === 'var'                 => ['var', $t[1]],
            $t[0] === '('                   => $this->closing($this->expression()),
            default                         => throw new InvalidArgumentException(lang('Messages.taxFormulaSyntax', [$t[1]])),
        };
    }

    /**
     * Expect ')' after a parenthesised expression.
     *
     * @param array<int|string, mixed> $node Inner expression.
     *
     * @return array<int|string, mixed>
     */
    private function closing(array $node): array
    {
        $t = $this->peek();

        if ($t === null || $t[0] !== ')') {
            throw new InvalidArgumentException(lang('Messages.taxFormulaParen'));
        }

        $this->pos++;

        return $node;
    }

    /**
     * @return array{0: string, 1: string}|null The current token.
     */
    private function peek(): ?array
    {
        return $this->tokens[$this->pos] ?? null;
    }

    /**
     * Evaluate a tree.
     *
     * @param array<int|string, mixed> $node Tree.
     * @param array<string, string>    $vars Variable values.
     *
     * @return string
     *
     * @throws InvalidArgumentException Division by zero.
     */
    private static function run(array $node, array $vars): string
    {
        return match ($node[0]) {
            'num' => $node[1],
            'var' => $vars[$node[1]],
            'neg' => bcmul(self::run($node[1], $vars), '-1', self::SCALE),
            'op'  => self::apply($node[1], self::run($node[2], $vars), self::run($node[3], $vars)),
        };
    }

    /**
     * One arithmetic step.
     *
     * @param string $op Operator.
     * @param string $a  Left value.
     * @param string $b  Right value.
     *
     * @return string
     */
    private static function apply(string $op, string $a, string $b): string
    {
        if ($op === '/' && bccomp($b, '0', self::SCALE) === 0) {
            throw new InvalidArgumentException(lang('Messages.taxFormulaDivision'));
        }

        return match ($op) {
            '+' => bcadd($a, $b, self::SCALE),
            '-' => bcsub($a, $b, self::SCALE),
            '*' => bcmul($a, $b, self::SCALE),
            '/' => bcdiv($a, $b, self::SCALE),
        };
    }

    /**
     * Two results are equal within 0.0001 (test values for the linearity check).
     *
     * @param string $a Value.
     * @param string $b Value.
     *
     * @return bool
     */
    private static function close(string $a, string $b): bool
    {
        $diff = bcsub($a, $b, self::SCALE);

        return bccomp(ltrim($diff, '-'), '0.0001', self::SCALE) < 0;
    }

    /**
     * Whether a tree uses a variable.
     *
     * @param array<int|string, mixed> $node Tree.
     * @param string                   $name Variable.
     *
     * @return bool
     */
    private static function uses(array $node, string $name): bool
    {
        return match ($node[0]) {
            'var'   => $node[1] === $name,
            'neg'   => self::uses($node[1], $name),
            'op'    => self::uses($node[2], $name) || self::uses($node[3], $name),
            default => false,
        };
    }
}
