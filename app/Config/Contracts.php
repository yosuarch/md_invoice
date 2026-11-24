<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Contract (Kontrak) rules, see .guidelines/compliance.md §6.
 */
class Contracts extends BaseConfig
{
    /**
     * Funding sources (codes) that are state money: no exclusivity, procurement reference required,
     * validity within one fiscal year. A public school without a funding source counts as state money too.
     *
     * @var list<string>
     */
    public array $stateFunding = ['BOSP', 'BOS_MADRASAH', 'BOS_REGIONAL', 'APBD', 'APBN'];

    /** Ceiling use (percent of the ceiling) from which the contract is shown as nearly used. */
    public int $warnPercent = 80;

    /** Days before the end date from which a contract is "expiring soon". */
    public int $expiringDays = 30;

    /** Call-off orders of a state-funded contract closer together than this (days) get a splitting notice. */
    public int $splitNoticeDays = 14;
}
