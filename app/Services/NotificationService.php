<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\NotificationModel;

/**
 * In-app notifications (bell in the top bar). A notification has a type (text: lang('Notifications.<type>', params)),
 * parameters and a link. Email can be added later on top of this (Config\Email is not set up yet).
 */
final class NotificationService
{
    /** Notification types (keys in Notifications.php). */
    public const PRICE_APPROVAL_REQUESTED = 'priceApprovalRequested';
    public const PRICE_APPROVED           = 'priceApproved';
    public const PRICE_REJECTED           = 'priceRejected';

    public function __construct(private readonly NotificationModel $model = new NotificationModel())
    {
    }

    /**
     * Whether a group's permission list grants a permission (exact or "scope.*" / "*").
     *
     * @param list<string> $granted Matrix entries of a group.
     * @param string       $perm    Permission, e.g. "prices.override".
     *
     * @return bool
     */
    public static function grants(array $granted, string $perm): bool
    {
        $scope = strstr($perm, '.', true) ?: $perm;

        return in_array($perm, $granted, true) || in_array($scope . '.*', $granted, true) || in_array('*', $granted, true);
    }

    /**
     * Groups that have a permission.
     *
     * @param string                              $perm   Permission.
     * @param array<string, list<string>>|null    $matrix Group matrix (default: AuthGroups).
     *
     * @return list<string>
     */
    public static function groupsWith(string $perm, ?array $matrix = null): array
    {
        $matrix ??= setting('AuthGroups.matrix');

        return array_values(array_keys(array_filter($matrix, static fn (array $granted): bool => self::grants($granted, $perm))));
    }

    /**
     * Active (not banned, not deleted) users that have a permission through a group or directly.
     *
     * @param string $perm Permission.
     *
     * @return list<int>
     */
    public function usersWith(string $perm): array
    {
        $db     = db_connect();
        $groups = self::groupsWith($perm);
        $ids    = [];

        if ($groups !== []) {
            foreach ($db->table('auth_groups_users')->select('user_id')->whereIn('group', $groups)->get()->getResultArray() as $row) {
                $ids[(int) $row['user_id']] = true;
            }
        }

        foreach ($db->table('auth_permissions_users')->select('user_id')->where('permission', $perm)->get()->getResultArray() as $row) {
            $ids[(int) $row['user_id']] = true;
        }

        if ($ids === []) {
            return [];
        }

        $active = $db->table('users')->select('id')->whereIn('id', array_keys($ids))->where('deleted_at', null)
            ->groupStart()->where('status', null)->orWhere('status !=', 'banned')->groupEnd()
            ->get()->getResultArray();

        return array_map(static fn (array $r): int => (int) $r['id'], $active);
    }

    /**
     * Notify every user with a permission (except the actor).
     *
     * @param string               $perm      Permission, e.g. "prices.override".
     * @param string               $type      Notification type.
     * @param array<int, string>   $params    Text parameters.
     * @param string               $url       Relative link, e.g. "proposals/12".
     * @param int|null             $exceptUser User not to notify (the one who caused it).
     *
     * @return int Notifications written.
     */
    public function notifyPermission(string $perm, string $type, array $params, string $url, ?int $exceptUser = null): int
    {
        $count = 0;

        foreach ($this->usersWith($perm) as $userId) {
            if ($userId !== $exceptUser) {
                $this->notifyUser($userId, $type, $params, $url);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Notify one user.
     *
     * @param int                $userId User id.
     * @param string             $type   Notification type.
     * @param array<int, string> $params Text parameters.
     * @param string             $url    Relative link.
     *
     * @return void
     */
    public function notifyUser(int $userId, string $type, array $params, string $url): void
    {
        $this->model->insert([
            'user_id'    => $userId,
            'type'       => $type,
            'params'     => json_encode(array_values($params), JSON_UNESCAPED_UNICODE),
            'url'        => $url,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Number of unread notifications.
     *
     * @param int $userId User id.
     *
     * @return int
     */
    public function unreadCount(int $userId): int
    {
        return $this->model->where('user_id', $userId)->where('read_at', null)->countAllResults();
    }

    /**
     * Latest notifications with their text.
     *
     * @param int $userId User id.
     * @param int $limit  Max rows.
     *
     * @return list<array<string, mixed>> Rows + 'text'.
     */
    public function latest(int $userId, int $limit = 10): array
    {
        $rows = $this->model->where('user_id', $userId)->orderBy('id', 'DESC')->findAll($limit);

        foreach ($rows as &$row) {
            $row['text'] = self::text($row);
        }

        return $rows;
    }

    /**
     * Screen text of a notification.
     *
     * @param array<string, mixed> $row Notification row.
     *
     * @return string
     */
    public static function text(array $row): string
    {
        $params = json_decode((string) ($row['params'] ?? ''), true);

        return lang('Notifications.' . $row['type'], is_array($params) ? $params : []);
    }

    /**
     * Mark one notification as read; returns its link (null when it is not the user's).
     *
     * @param int $id     Notification id.
     * @param int $userId Current user.
     *
     * @return string|null
     */
    public function markRead(int $id, int $userId): ?string
    {
        $row = $this->model->where('user_id', $userId)->find($id);

        if ($row === null) {
            return null;
        }

        if ($row['read_at'] === null) {
            $this->model->update($id, ['read_at' => date('Y-m-d H:i:s')]);
        }

        return (string) $row['url'];
    }

    /**
     * Mark all notifications of a user as read.
     *
     * @param int $userId User id.
     *
     * @return void
     */
    public function markAllRead(int $userId): void
    {
        $this->model->where('user_id', $userId)->where('read_at', null)->set('read_at', date('Y-m-d H:i:s'))->update();
    }
}
