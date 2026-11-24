<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\NotificationService;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * In-app notifications of the current user (bell in the top bar): list, open (marks read and follows the link),
 * mark all as read. Every user only sees their own rows.
 */
class Notifications extends BaseController
{
    /**
     * Latest notifications of the current user.
     *
     * @return string
     */
    public function index(): string
    {
        return view('notifications/index', ['items' => (new NotificationService())->latest($this->userId(), 100)]);
    }

    /**
     * Mark a notification as read and open its link.
     *
     * @param int $id Notification id.
     *
     * @return RedirectResponse
     */
    public function open(int $id): RedirectResponse
    {
        $url = (new NotificationService())->markRead($id, $this->userId());

        // Only app-relative links (never an external redirect).
        if ($url === null || $url === '' || preg_match('#^[a-z0-9/_?=&.-]+$#i', $url) !== 1 || str_starts_with($url, '//')) {
            return redirect()->to('notifications');
        }

        return redirect()->to(ltrim($url, '/'));
    }

    /**
     * Mark every notification of the current user as read.
     *
     * @return RedirectResponse
     */
    public function readAll(): RedirectResponse
    {
        (new NotificationService())->markAllRead($this->userId());

        return redirect()->back()->with('message', lang('Notifications.allRead'));
    }
}
