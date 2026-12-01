<?php

declare(strict_types=1);

namespace App\Models;

/**
 * export_template: saved data exports (Exports controller). Fields / filters are JSON; a template is private to its
 * creator unless shared. Edited or deleted by its creator or an app administrator (users.manage).
 */
class ExportTemplateModel extends BaseModel
{
    protected $table           = 'export_template';
    protected array $lowercase = ['name'];
    protected $allowedFields   = ['name', 'dataset', 'fields', 'filters', 'format', 'mode', 'is_shared', 'created_by'];
    protected array $nullable  = ['filters', 'created_by'];

    protected $validationRules = [
        'name'      => 'required|max_length[120]',
        'dataset'   => 'required|max_length[64]',
        'fields'    => 'required',
        'format'    => 'required|in_list[csv,xlsx]',
        'mode'      => 'required|in_list[readable,raw]',
        'is_shared' => 'permit_empty|in_list[0,1]',
    ];

    /**
     * Templates a user may use: their own and the shared ones, with the creator's name, newest first.
     *
     * @param int               $userId   User id.
     * @param list<string>|null $datasets Only these dataset keys (the ones the user may export).
     *
     * @return list<array<string, mixed>>
     */
    public function visibleTo(int $userId, ?array $datasets = null): array
    {
        $query = $this->select('export_template.*, COALESCE(NULLIF(u.full_name, \'\'), u.username) AS creator_name')
            ->join('users u', 'u.id = export_template.created_by', 'left')
            ->groupStart()->where('export_template.created_by', $userId)->orWhere('export_template.is_shared', 1)->groupEnd()
            ->orderBy('export_template.updated_at', 'DESC');

        if ($datasets !== null) {
            if ($datasets === []) {
                return [];
            }

            $query->whereIn('export_template.dataset', $datasets);
        }

        return $query->findAll();
    }

    /**
     * Decoded template (fields / filters as arrays).
     *
     * @param array<string, mixed> $row Template row.
     *
     * @return array<string, mixed>
     */
    public static function decode(array $row): array
    {
        $row['fields']  = json_decode((string) $row['fields'], true) ?: [];
        $row['filters'] = json_decode((string) ($row['filters'] ?? ''), true) ?: [];

        return $row;
    }
}
