<?php

declare(strict_types=1);

namespace App\Services;

use Config\Help;

/**
 * In-app help: which guides a user may read (by permission) and where their content lives.
 */
final class HelpGuide
{
    /**
     * Topics visible for a user (pure): no permissions = everyone, else any of them.
     *
     * @param array<string, array<string, mixed>> $topics Config\Help::$topics.
     * @param callable(string): bool              $can    Permission check.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function visible(array $topics, callable $can): array
    {
        return array_filter($topics, static function (array $t) use ($can): bool {
            foreach ($t['permissions'] as $permission) {
                if ($can($permission)) {
                    return true;
                }
            }

            return $t['permissions'] === [];
        });
    }

    /**
     * Topics visible for the current user.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forCurrentUser(): array
    {
        return self::visible(config(Help::class)->topics, static fn (string $p): bool => user_can($p));
    }

    /**
     * View name of a guide in the screen language (falls back to Indonesian).
     *
     * @param string $topic  Topic key.
     * @param string $locale Screen language.
     *
     * @return string
     */
    public static function view(string $topic, string $locale): string
    {
        $locale = in_array($locale, ['id', 'en'], true) ? $locale : 'id';

        return is_file(APPPATH . "Views/help/{$locale}/{$topic}.php") ? "help/{$locale}/{$topic}" : "help/id/{$topic}";
    }

    /**
     * Table of contents of a rendered guide: its <h2 id="…"> headings (pure).
     *
     * @param string $html Rendered guide.
     *
     * @return list<array{id: string, title: string}>
     */
    public static function contents(string $html): array
    {
        preg_match_all('/<h2[^>]*\sid="([^"]+)"[^>]*>(.*?)<\/h2>/s', $html, $m, PREG_SET_ORDER);

        return array_map(static fn (array $h): array => ['id' => $h[1], 'title' => trim(strip_tags($h[2]))], $m);
    }
}
