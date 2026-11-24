<?php

declare(strict_types=1);

namespace App\Models;

/**
 * deletion_request: an app administrator's request to soft-delete a record, decided by another user
 * (records.delete_approve). Written through App\Services\DeletionService; audited, never deleted.
 */
class DeletionRequestModel extends BaseModel
{
    public const STATUSES = ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'];

    protected $table          = 'deletion_request';
    protected $useSoftDeletes = false;
    protected array $lowercase = [];
    protected $allowedFields  = [
        'entity_type', 'entity_id', 'label', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at',
        'decision_note', 'deleted_children', 'restored_at', 'restored_by',
    ];
    protected array $nullable = ['decided_by', 'decided_at', 'decision_note', 'deleted_children', 'restored_at', 'restored_by'];

    protected $validationRules = [
        'entity_type' => 'required|max_length[32]',
        'entity_id'   => 'required|is_natural_no_zero',
        'label'       => 'required|max_length[200]',
        'reason'      => 'required|max_length[2000]',
        'status'      => 'required|in_list[PENDING,APPROVED,REJECTED,CANCELLED]',
    ];

    /**
     * Requests with the names of the requester and the decider, newest first.
     *
     * @return $this
     */
    public function withUsers(): self
    {
        return $this->select('deletion_request.*, r.username AS requester_username, r.full_name AS requester_name,'
            . ' d.username AS decider_username, d.full_name AS decider_name')
            ->join('users r', 'r.id = deletion_request.requested_by', 'left')
            ->join('users d', 'd.id = deletion_request.decided_by', 'left')
            ->orderBy('deletion_request.id', 'DESC');
    }

    /**
     * Pending request of a record, if any.
     *
     * @param string $type Entity type.
     * @param int    $id   Record id.
     *
     * @return array<string, mixed>|null
     */
    public function pendingFor(string $type, int $id): ?array
    {
        return $this->where(['entity_type' => $type, 'entity_id' => $id, 'status' => 'PENDING'])->first();
    }
}
