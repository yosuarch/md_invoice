<?php

declare(strict_types=1);

use App\Controllers\Dashboard;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Dashboard animated order pipeline: which cards become steps, their warnings and what stays as a card.
 *
 * @internal
 */
final class PipelineFlowTest extends CIUnitTestCase
{
    /**
     * Dashboard card as built by Dashboard::getStats() / getPipeline().
     *
     * @param string     $key   Card key.
     * @param int|string $value Count or formatted amount.
     *
     * @return array<string, mixed>
     */
    private function card(string $key, int|string $value): array
    {
        return ['key' => $key, 'label' => $key, 'value' => $value, 'icon' => 'x', 'color' => 'danger', 'url' => 'u/' . $key];
    }

    public function testStepsFollowTheOrderAndTakeTheirWarnings(): void
    {
        $stats    = [$this->card('open_proposals', 4), $this->card('unpaid', 0), $this->card('past_due', 2), $this->card('received_month', 'Rp 1')];
        $pipeline = [$this->card('deliveries_open', 1), $this->card('expiring', 1), $this->card('to_invoice', 0), $this->card('refunds_due', 3), $this->card('team_overdue', 1)];

        $result = Dashboard::pipelineFlow($stats, $pipeline);

        $this->assertSame(['open_proposals', 'to_invoice', 'unpaid', 'deliveries_open'], array_column($result['flow'], 'key'), 'flow order, missing steps skipped');
        $this->assertSame('expiring', $result['flow'][0]['warn']['key']);
        $this->assertSame('past_due', $result['flow'][2]['warn']['key']);
        $this->assertNull($result['flow'][1]['warn']);
        $this->assertSame([true, false, false, true], array_column($result['flow'], 'busy'));
        $this->assertSame(['refunds_due', 'team_overdue'], array_column($result['pipeline'], 'key'), 'steps and warnings leave the card grid');
    }

    public function testFewerThanTwoStepsKeepsTheCards(): void
    {
        $pipeline = [$this->card('to_ship', 2), $this->card('refunds_due', 1)];

        $this->assertSame(['flow' => [], 'pipeline' => $pipeline], Dashboard::pipelineFlow([], $pipeline));
        $this->assertSame(['flow' => [], 'pipeline' => []], Dashboard::pipelineFlow([], []));
    }
}
