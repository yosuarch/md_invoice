<?php

declare(strict_types=1);

use App\Libraries\TaxFormula;
use App\Models\TaxRateModel;
use App\Services\CalcSettings;
use App\Services\DocumentTotals;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Custom tax formula per tax code (Settings → Tax rates): safe evaluation, validation (linear in the amount) and
 * the totals of lines that carry a formula (database.md §11.4).
 *
 * @internal
 */
final class TaxFormulaTest extends CIUnitTestCase
{
    public function testEvaluatesArithmeticWithPrecedence(): void
    {
        $this->assertSame(0, bccomp('110000', TaxFormula::evaluate('base * rate / 100', '1000000', '1000000', '11'), 6));
        $this->assertSame(0, bccomp('110000', TaxFormula::evaluate('dpp * (rate / 100)', '9', '1000000', '11'), 6));
        $this->assertSame(0, bccomp('1100000', TaxFormula::evaluate('base * 11 / 12 * rate / 100', '10000000', '0', '12'), 6));
        $this->assertSame(0, bccomp('5', TaxFormula::evaluate('-(-base) / 2', '10', '0', '0'), 6));
        $this->assertSame(0, bccomp('0.5', TaxFormula::evaluate('base * .05', '10', '0', '0'), 6));
    }

    public function testNormalizes(): void
    {
        $this->assertNull(TaxFormula::normalize('   '));
        $this->assertSame('dpp * rate / 100', TaxFormula::normalize("  DPP  *\trate / 100 "));
    }

    public function testValidFormulas(): void
    {
        $this->assertNull(TaxFormula::validate(null));
        $this->assertNull(TaxFormula::validate(''));
        $this->assertNull(TaxFormula::validate('dpp * rate / 100'));
        $this->assertNull(TaxFormula::validate('base * 11 / 12 * rate / 100'));
        $this->assertNull(TaxFormula::validate('(base + dpp) * rate / 200'));
    }

    public function testRejectsInvalidFormulas(): void
    {
        $this->assertNotNull(TaxFormula::validate('base * rate /'));           // ends too early
        $this->assertNotNull(TaxFormula::validate('(base * rate'));            // missing )
        $this->assertNotNull(TaxFormula::validate('price * rate / 100'));      // unknown variable
        $this->assertNotNull(TaxFormula::validate('system("x")'));             // no functions
        $this->assertNotNull(TaxFormula::validate('rate / 100'));              // does not use the amount
        $this->assertNotNull(TaxFormula::validate('base * rate / 100 + 1000')); // fixed amount: not linear
        $this->assertNotNull(TaxFormula::validate('base * base / 100'));        // not linear
        $this->assertNotNull(TaxFormula::validate('base / (rate - rate)'));     // division by zero
        $this->assertNotNull(TaxFormula::validate('0 - base * rate / 100'));    // negative tax
        $this->assertNotNull(TaxFormula::validate(str_repeat('base+', 60) . 'base'));
    }

    public function testFormulaNeedsARate(): void
    {
        $this->assertNotSame([], TaxRateModel::formulaErrors(['formula' => 'dpp * rate / 100', 'rate' => '0']));
        $this->assertSame([], TaxRateModel::formulaErrors(['formula' => 'dpp * rate / 100', 'rate' => '12']));
        $this->assertSame([], TaxRateModel::formulaErrors(['formula' => '', 'rate' => '0']));
    }

    public function testCoefficient(): void
    {
        $this->assertSame(0, bccomp('0.11', TaxFormula::coefficient('dpp * rate / 100', '12', 11, 12), 10));
        $this->assertSame(0, bccomp('0.11', TaxFormula::coefficient('base * rate / 100', '11'), 10));
    }

    public function testDefaultFormulaGivesTheSameAmounts(): void
    {
        foreach (['LINE', 'TOTAL'] as $mode) {
            $s     = new CalcSettings($mode);
            $lines = [
                ['quantity' => '3', 'unit_price' => '10333.33', 'tax_rate' => '12', 'dpp_num' => 11, 'dpp_den' => 12],
                ['quantity' => '1', 'unit_price' => '20454.55', 'tax_rate' => '12', 'dpp_num' => 11, 'dpp_den' => 12],
                ['quantity' => '150', 'price_base' => 'INCL', 'unit_price_incl' => '190000', 'discount_incl' => '0', 'tax_rate' => '12', 'dpp_num' => 11, 'dpp_den' => 12],
            ];
            $withFormula = array_map(static fn (array $l): array => $l + ['tax_formula' => 'dpp * rate / 100'], $lines);

            $this->assertSame(DocumentTotals::calculate($lines, '0', $s), DocumentTotals::calculate($withFormula, '0', $s), $mode);
        }
    }

    public function testCustomFormulaOnLines(): void
    {
        $s = new CalcSettings('LINE');
        // Half the rate on the full price (e.g. a reduced tax defined by regulation).
        $t = DocumentTotals::calculate([['quantity' => '2', 'unit_price' => '500000', 'tax_rate' => '10', 'tax_formula' => 'base * rate / 200']], '0', $s);
        $this->assertSame('1000000.00', $t['subtotal']);
        $this->assertSame('50000.00', $t['tax_total']);
        $this->assertSame('1050000.00', $t['grand_total']);

        // Incl. tax: the typed total stays exact, the excl. part uses 1 + 5 %.
        $t = DocumentTotals::calculate([['quantity' => '1', 'price_base' => 'INCL', 'unit_price_incl' => '1050000', 'discount_incl' => '0', 'tax_rate' => '10', 'tax_formula' => 'base * rate / 200']], '0', $s);
        $this->assertSame('1000000.00', $t['subtotal']);
        $this->assertSame('1050000.00', $t['grand_total']);
        $this->assertSame('1000000.000000', DocumentTotals::exclFromIncl('1050000', '10', $s, null, null, 'base * rate / 200'));
        $this->assertSame('1050000.00', DocumentTotals::inclFromExcl('1000000', '10', $s, null, null, 'base * rate / 200'));
    }

    public function testInvalidOrRatelessFormulaFallsBackToDefault(): void
    {
        $this->assertNull(DocumentTotals::formula(['tax_formula' => 'base + 1', 'tax_rate' => '11']));
        $this->assertNull(DocumentTotals::formula(['tax_formula' => 'base * rate / 100', 'tax_rate' => '0']));
        $this->assertSame('base * rate / 100', DocumentTotals::formula(['tax_formula' => 'BASE * rate / 100', 'tax_rate' => '11']));
    }
}
