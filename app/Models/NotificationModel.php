<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * notification: in-app notifications per user (type + params rendered with lang('Notifications.<type>', params)).
 * Not business data: no audit rows, no soft delete. Written by App\Services\NotificationService.
 */
class NotificationModel extends Model
{
    protected $table          = 'notification';
    protected $returnType     = 'array';
    protected $allowedFields  = ['user_id', 'type', 'params', 'url', 'read_at', 'created_at'];
    protected $useTimestamps  = false;
    protected $useSoftDeletes = false;
}
