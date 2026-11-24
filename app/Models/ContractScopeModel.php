<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Lookup: contract scope (CONSTRUCTION, ELECTRICAL, MECHANICAL, FURNITURE, OTHER), ordered by sort_order.
 */
class ContractScopeModel extends LookupModel
{
    protected $table         = 'contract_scope';
    protected $allowedFields = ['code', 'name', 'sort_order'];
    protected array $nullable = [];
    protected array $referencedBy = ['contract' => 'scope_id'];

    protected $validationRules = [
        'code'       => 'required|max_length[32]|regex_match[/^[A-Z][A-Z0-9_]*$/]|is_unique[contract_scope.code,id,{id}]',
        'name'       => 'required|max_length[64]',
        'sort_order' => 'permit_empty|is_natural|less_than[65536]',
    ];

    protected $validationMessages = [
        'code' => [
            'regex_match' => 'Use UPPER_SNAKE_CASE (A-Z, 0-9, _), starting with a letter.',
            'is_unique'   => 'This code already exists.',
        ],
    ];

    /**
     * Select options: id => name, in sort order.
     *
     * @param string $labelColumn Column used as label.
     *
     * @return array<int, string>
     */
    public function options(string $labelColumn = 'name'): array
    {
        $out = [];

        foreach ($this->orderBy('sort_order')->orderBy('name')->findAll() as $row) {
            $out[(int) $row['id']] = $row[$labelColumn];
        }

        return $out;
    }
}
