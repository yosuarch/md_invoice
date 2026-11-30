<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContractModel;
use App\Models\ContractStageModel;
use App\Models\ProposalItemModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Payment schedule (termin) of customer contracts, optional (compliance.md §6). A contract with stages takes one order:
 * - the project value is the contract's one approved project proposal (call-off); the stages split it by percent
 *   (set per contract, together 100 %, fixed once the contract is active);
 * - DOWN_PAYMENT: invoiced once the project is approved (with state money only with a guarantee reference);
 *   PROGRESS: only after its progress handover (BAST); RETENTION: only after the final BAST and the maintenance
 *   period (planned date); stages are invoiced in order, each once (a void invoice frees the stage again);
 * - a stage invoice has one line per project line: the stage's share (the last stage takes the rounding rest),
 *   quantity 1 "LS", the line's tax and goods / service type (so tax and withholding stay right).
 */
final class ContractStageService
{
    public function __construct(private readonly ContractStageModel $stages = new ContractStageModel())
    {
    }

    /**
     * Problems of a stage plan (pure): percentages > 0 and together 100, down payment first, retention last,
     * at most one of each.
     *
     * @param list<array{kind: string, percent: string}> $rows Stages in order.
     * @param bool                                       $complete Require the 100 % total (activation).
     *
     * @return list<string> Language keys.
     */
    public static function planErrors(array $rows, bool $complete): array
    {
        $errors = [];
        $sum    = '0';
        $kinds  = array_column($rows, 'kind');

        if ($rows === [] && $complete) {
            return ['Contracts.stagesRequired'];
        }

        foreach ($rows as $r) {
            if (! is_numeric($r['percent']) || bccomp((string) $r['percent'], '0', 2) <= 0) {
                $errors[] = 'Contracts.stagePercentInvalid';
                break;
            }

            $sum = bcadd($sum, (string) $r['percent'], 2);
        }

        if (bccomp($sum, '100', 2) > 0 || ($complete && bccomp($sum, '100', 2) !== 0)) {
            $errors[] = 'Contracts.stagesNot100';
        }

        $dp  = array_keys($kinds, 'DOWN_PAYMENT', true);
        $ret = array_keys($kinds, 'RETENTION', true);

        if (count($dp) > 1 || ($dp !== [] && $dp[0] !== 0)) {
            $errors[] = 'Contracts.downPaymentFirst';
        }

        if (count($ret) > 1 || ($ret !== [] && $ret[0] !== count($rows) - 1)) {
            $errors[] = 'Contracts.retentionLast';
        }

        return array_values(array_unique($errors));
    }

    /**
     * Line amounts of a stage invoice (pure): each project line's share; the last stage takes what is left.
     *
     * @param list<string>          $lineTotals Project line totals (excl. tax), in line order.
     * @param string                $percent    Stage percent.
     * @param list<string>          $previous   Amounts per line already invoiced by earlier stages.
     * @param bool                  $last       Last stage.
     * @param callable(string): string $round   Rounding of amounts (CalcSettings).
     *
     * @return list<string>
     */
    public static function lineAmounts(array $lineTotals, string $percent, array $previous, bool $last, callable $round): array
    {
        $out = [];

        foreach ($lineTotals as $i => $total) {
            $out[] = $last
                ? bcsub((string) $total, (string) ($previous[$i] ?? '0'), 2)
                : $round(bcdiv(bcmul((string) $total, $percent, 6), '100', 6));
        }

        return $out;
    }

    /**
     * Amount (incl. tax) of each stage of a project value and the sum of the percentages (pure, for display): each
     * stage R(value × percent / 100); the last stage takes what is left when the plan totals 100 %.
     *
     * @param string|null                $value  Project total incl. tax (null = no approved project yet).
     * @param list<array<string, mixed>> $stages Stages (id, percent), in order.
     * @param CalcSettings|null          $s      Rounding (null = the company's).
     *
     * @return array{amounts: array<int, string|null>, percent_total: string, complete: bool}
     */
    public static function planAmounts(?string $value, array $stages, ?CalcSettings $s = null): array
    {
        $sum = '0';

        foreach ($stages as $stage) {
            $sum = bcadd($sum, (string) $stage['percent'], 2);
        }

        $complete = bccomp($sum, '100', 2) === 0;
        $amounts  = [];
        $given    = '0';
        $last     = array_key_last($stages);

        foreach ($stages as $k => $stage) {
            if ($value === null) {
                $amounts[(int) $stage['id']] = null;

                continue;
            }

            $amount = $complete && $k === $last
                ? bcsub($value, $given, 2)
                : ($s ?? CalcSettings::current())->round(bcdiv(bcmul($value, (string) $stage['percent'], 6), '100', 6));
            $given  = bcadd($given, $amount, 2);
            $amounts[(int) $stage['id']] = $amount;
        }

        return ['amounts' => $amounts, 'percent_total' => $sum, 'complete' => $complete];
    }

    /**
     * Why a stage cannot be invoiced (pure), or null.
     *
     * @param array<string, mixed> $stage      Stage (kind, planned_date, guarantee_reference, bast_number, invoice_id).
     * @param bool                 $prevDone   All earlier stages invoiced.
     * @param bool                 $hasProject Approved project proposal exists.
     * @param string               $status     Contract display status.
     * @param bool                 $state      State money.
     * @param string               $today      Y-m-d.
     *
     * @return string|null Language key.
     */
    public static function invoiceBlock(array $stage, bool $prevDone, bool $hasProject, string $status, bool $state, string $today): ?string
    {
        return match (true) {
            ! empty($stage['invoice_id'])                                       => 'Contracts.stageInvoiced',
            ! in_array($status, ['ACTIVE', 'EXPIRED', 'COMPLETED'], true)       => 'Contracts.stageContractNotActive',
            ! $hasProject                                                       => 'Contracts.stageNoProject',
            ! $prevDone                                                         => 'Contracts.stagePrevious',
            $stage['kind'] === 'DOWN_PAYMENT' && $state && trim((string) ($stage['guarantee_reference'] ?? '')) === '' => 'Contracts.stageNeedsGuarantee',
            $stage['kind'] !== 'DOWN_PAYMENT' && empty($stage['bast_number'])   => 'Contracts.stageNeedsBast',
            $stage['kind'] === 'RETENTION' && ! empty($stage['planned_date']) && $stage['planned_date'] > $today => 'Contracts.stageMaintenance',
            default                                                             => null,
        };
    }

    /**
     * Replace the payment schedule of a DRAFT customer contract (no rows = no schedule).
     *
     * @param int                        $contractId Contract id.
     * @param list<array<string, mixed>> $rows       Rows: kind, title, percent, planned_date.
     *
     * @return void
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function savePlan(int $contractId, array $rows): void
    {
        $rows = array_values(array_filter(array_map(static fn (array $r): array => [
            'kind'         => in_array($r['kind'] ?? '', ContractStageModel::KINDS, true) ? $r['kind'] : 'PROGRESS',
            'title'        => trim((string) ($r['title'] ?? '')),
            'percent'      => trim(str_replace(',', '.', (string) ($r['percent'] ?? ''))),
            'planned_date' => trim((string) ($r['planned_date'] ?? '')) ?: null,
        ], $rows), static fn (array $r): bool => $r['title'] !== '' || $r['percent'] !== ''));

        $errors = self::planErrors($rows, false);

        foreach ($rows as $r) {
            if ($r['title'] === '') {
                $errors[] = 'Contracts.stageTitleRequired';
                break;
            }
        }

        if ($errors !== []) {
            throw new ValidationFailed(['stages' => implode(' ', array_map(static fn (string $k): string => lang($k), array_unique($errors)))]);
        }

        Transaction::run(function (BaseConnection $db) use ($contractId, $rows): void {
            $contract = $db->query('SELECT * FROM contract WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$contractId])->getRowArray()
                ?? throw new RuntimeException(lang('Contracts.notFound'));

            if ($contract['status'] !== 'DRAFT' || $contract['party_type'] !== 'CUSTOMER') {
                throw new RuntimeException(lang('Contracts.stagesOnlyDraft'));
            }

            foreach ($this->stages->where('contract_id', $contractId)->findAll() as $old) {
                $this->stages->delete((int) $old['id']);
            }

            foreach ($rows as $i => $r) {
                if ($this->stages->insert($r + ['contract_id' => $contractId, 'stage_no' => $i + 1]) === false) {
                    throw new ValidationFailed($this->stages->errors());
                }
            }
        });
    }

    /**
     * Record the guarantee (bank / insurance) of a down payment.
     *
     * @param int    $stageId   Stage id.
     * @param string $reference Guarantee number / issuer.
     *
     * @return void
     */
    public function setGuarantee(int $stageId, string $reference): void
    {
        $stage = $this->stages->forContract($this->contractOf($stageId))[$this->indexOf($stageId)] ?? throw new RuntimeException(lang('Contracts.notFound'));

        if ($stage['kind'] !== 'DOWN_PAYMENT' || ! empty($stage['invoice_id'])) {
            throw new RuntimeException(lang('Contracts.guaranteeNotEditable'));
        }

        $this->stages->update($stageId, ['guarantee_reference' => mb_substr(trim($reference), 0, 128) ?: null]);
    }

    /**
     * Record the handover (BAST) of a progress / retention stage: number from the BAST series.
     *
     * @param int                  $stageId Stage id.
     * @param array<string, mixed> $data    bast_date, bast_received_by, work_progress, bast_note.
     *
     * @return string BAST number.
     *
     * @throws ValidationFailed|RuntimeException
     */
    public function recordBast(int $stageId, array $data): string
    {
        return Transaction::run(function (BaseConnection $db) use ($stageId, $data): string {
            $stage    = $db->query('SELECT * FROM contract_stage WHERE id = ? FOR UPDATE', [$stageId])->getRowArray() ?? throw new RuntimeException(lang('Contracts.notFound'));
            $contract = (new ContractModel())->find((int) $stage['contract_id']);

            if ($stage['kind'] === 'DOWN_PAYMENT' || ! empty($stage['bast_number'])) {
                throw new RuntimeException(lang('Contracts.bastNotPossible'));
            }

            if (! in_array(ContractModel::displayStatus($contract), ['ACTIVE', 'EXPIRED', 'COMPLETED'], true)) {
                throw new RuntimeException(lang('Contracts.stageContractNotActive'));
            }

            $date     = trim((string) ($data['bast_date'] ?? ''));
            $by       = trim((string) ($data['bast_received_by'] ?? ''));
            $progress = trim(str_replace(',', '.', (string) ($data['work_progress'] ?? '')));
            $errors   = [];

            if (\DateTimeImmutable::createFromFormat('!Y-m-d', $date) === false || $date > date('Y-m-d')) {
                $errors['bast_date'] = lang('Contracts.bastDateInvalid');
            }

            if ($by === '') {
                $errors['bast_received_by'] = lang('Contracts.bastReceiverRequired');
            }

            if ($progress !== '' && (! is_numeric($progress) || $progress < 0 || $progress > 100)) {
                $errors['work_progress'] = lang('Contracts.progressInvalid');
            }

            if ($errors !== []) {
                throw new ValidationFailed($errors);
            }

            $number = (new DocumentSequence())->next('BAST');
            $this->stages->update($stageId, [
                'bast_number' => $number, 'bast_date' => $date, 'bast_received_by' => $by,
                'work_progress' => $progress !== '' ? $progress : null, 'bast_note' => trim((string) ($data['bast_note'] ?? '')) ?: null,
            ]);

            return $number;
        });
    }

    /**
     * Status of every stage for the contract page: invoice block reason (null = can be invoiced now).
     *
     * @param array<string, mixed>       $contract Contract row.
     * @param list<array<string, mixed>> $stages   forContract() rows.
     *
     * @return array<int, string|null> Stage id => language key or null.
     */
    public function blocks(array $contract, array $stages): array
    {
        $state      = (new ContractService())->stateFunded($contract);
        $hasProject = $this->projectProposal((int) $contract['id']) !== null;
        $status     = ContractModel::displayStatus($contract);
        $prevDone   = true;
        $out        = [];

        foreach ($stages as $s) {
            $out[(int) $s['id']] = self::invoiceBlock($s, $prevDone, $hasProject, $status, $state, date('Y-m-d'));
            $prevDone            = $prevDone && ! empty($s['invoice_id']);
        }

        return $out;
    }

    /**
     * Create the DRAFT invoice of a stage.
     *
     * @param int $stageId Stage id.
     * @param int $userId  Current user.
     *
     * @return int Invoice id.
     *
     * @throws RuntimeException
     */
    public function createInvoice(int $stageId, int $userId): int
    {
        return Transaction::run(function (BaseConnection $db) use ($stageId, $userId): int {
            $stage      = $db->query('SELECT * FROM contract_stage WHERE id = ? FOR UPDATE', [$stageId])->getRowArray() ?? throw new RuntimeException(lang('Contracts.notFound'));
            $contractId = (int) $stage['contract_id'];
            $contract   = (new ContractModel())->find($contractId);
            $stages     = $this->stages->forContract($contractId);
            $blocks     = $this->blocks($contract, $stages);
            $block      = array_key_exists($stageId, $blocks) ? $blocks[$stageId] : 'Contracts.notFound';

            if ($block !== null) {
                throw new RuntimeException(lang($block));
            }

            $project = $this->projectProposal($contractId) ?? throw new RuntimeException(lang('Contracts.stageNoProject'));
            $items   = (new ProposalItemModel())->where('proposal_id', (int) $project['id'])->orderBy('id')->findAll();
            $calc    = CalcSettings::current();
            $last    = (int) $stage['stage_no'] === count($stages);
            $amounts = self::lineAmounts(array_column($items, 'line_total'), (string) $stage['percent'], $this->invoicedPerLine($stages, count($items)), $last, static fn (string $v): string => $calc->round($v));
            $label   = lang('Contracts.stageLineTitle', [(int) $stage['stage_no'], up($stage['title']), rtrim(rtrim(number_format((float) $stage['percent'], 2, '.', ''), '0'), '.')], 'id');
            $lines   = [];

            foreach ($items as $i => $item) {
                $lines[] = [
                    'id'               => null,
                    'product_id'       => (int) $item['product_id'],
                    'variant_id'       => $item['variant_id'] !== null ? (int) $item['variant_id'] : null,
                    'item_title'       => mb_substr($label . ': ' . $item['item_title'], 0, 200),
                    'item_description' => lang('Contracts.stageLineDescription', [format_qty($item['cpi_quantity']), $item['unit_code'], format_idr($item['line_total'])], 'id'),
                    'unit_code'        => 'LS',
                    'item_type'        => $item['item_type'],
                    'quantity'         => '1',
                    'unit_price'       => $amounts[$i],
                    'discount_amount'  => '0',
                    'tax_rate'         => $item['tax_rate'],
                    'tax_code'         => $item['tax_code'],
                    'dpp_num'          => $item['dpp_num'] ?? null,
                    'dpp_den'          => $item['dpp_den'] ?? null,
                    'tax_formula'      => $item['tax_formula'] ?? null,
                    'price_base'       => 'EXCL',
                    'unit_price_incl'  => null,
                    'discount_incl'    => null,
                ];
            }

            return (new InvoiceService())->createForStage((int) $project['id'], $stageId, $lines, $userId);
        });
    }

    /**
     * The approved project proposal of a contract (its one non-cancelled call-off, approved), or null.
     *
     * @param int $contractId Contract id.
     *
     * @return array<string, mixed>|null
     */
    public function projectProposal(int $contractId): ?array
    {
        return db_connect()->table('client_proposal_list p')->select('p.*')->join('client_proposal_status s', 's.id = p.status_id')
            ->where('p.contract_id', $contractId)->where('p.deleted_at', null)->where('s.code', ProposalWorkflow::STORE_APPROVE)
            ->orderBy('p.id')->get()->getRowArray();
    }

    /**
     * Amount per project line already invoiced by the stages before (non-void stage invoices, line order).
     *
     * @param list<array<string, mixed>> $stages    forContract() rows.
     * @param int                        $lineCount Number of project lines.
     *
     * @return list<string>
     */
    private function invoicedPerLine(array $stages, int $lineCount): array
    {
        $sum = array_fill(0, $lineCount, '0');

        foreach ($stages as $s) {
            if (empty($s['invoice_id'])) {
                continue;
            }

            foreach (db_connect()->table('invoice_item')->select('line_total')->where('invoice_id', $s['invoice_id'])->where('deleted_at', null)->orderBy('id')->get()->getResultArray() as $i => $line) {
                if ($i < $lineCount) {
                    $sum[$i] = bcadd($sum[$i], (string) $line['line_total'], 2);
                }
            }
        }

        return $sum;
    }

    /**
     * Contract of a stage.
     *
     * @param int $stageId Stage id.
     *
     * @return int
     */
    private function contractOf(int $stageId): int
    {
        return (int) ($this->stages->find($stageId)['contract_id'] ?? throw new RuntimeException(lang('Contracts.notFound')));
    }

    /**
     * Position of a stage in its contract's list.
     *
     * @param int $stageId Stage id.
     *
     * @return int
     */
    private function indexOf(int $stageId): int
    {
        $list = array_column($this->stages->forContract($this->contractOf($stageId)), 'id');

        return (int) array_search((string) $stageId, array_map('strval', $list), true);
    }
}
