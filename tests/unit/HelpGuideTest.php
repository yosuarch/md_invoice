<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\HelpGuide;
use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Help;

/**
 * In-app help: guides per role (Config\Help permissions against the AuthGroups matrix), guide files in both
 * languages, titles / summaries in both language files, table of contents.
 *
 * @internal
 */
final class HelpGuideTest extends CIUnitTestCase
{
    /**
     * Topics a group sees (permission check through the AuthGroups matrix, wildcards included).
     *
     * @param string $group Group.
     *
     * @return list<string>
     */
    private function topicsFor(string $group): array
    {
        $matrix = config('AuthGroups')->matrix;
        $can    = static fn (string $p): bool => in_array($group, NotificationService::groupsWith($p, $matrix), true);

        return array_keys(HelpGuide::visible(config(Help::class)->topics, $can));
    }

    public function testGuidesPerRole(): void
    {
        $sales = $this->topicsFor('sales');
        $this->assertContains('start', $sales);
        $this->assertContains('proposals', $sales);
        $this->assertContains('contracts', $sales);
        $this->assertNotContains('system', $sales);
        $this->assertNotContains('purchasing', $sales);
        $this->assertNotContains('approvals', $sales);
        $this->assertNotContains('settings', $sales);

        $warehouse = $this->topicsFor('warehouse');
        $this->assertContains('deliveries', $warehouse);
        $this->assertNotContains('reports', $warehouse);

        $this->assertContains('approvals', $this->topicsFor('management'));
        $this->assertNotContains('system', $this->topicsFor('management'));
        $this->assertSame(array_keys(config(Help::class)->topics), $this->topicsFor('app_admin'));
    }

    public function testEveryGuideExistsInBothLanguages(): void
    {
        $en = include APPPATH . 'Language/en/Help.php';
        $id = include APPPATH . 'Language/id/Help.php';

        foreach (config(Help::class)->topics as $key => $topic) {
            foreach (['id', 'en'] as $locale) {
                $this->assertFileExists(APPPATH . "Views/help/{$locale}/{$key}.php");
            }

            foreach (['topic_', 'summary_'] as $prefix) {
                $this->assertArrayHasKey($prefix . $key, $en);
                $this->assertArrayHasKey($prefix . $key, $id);
            }

            $this->assertContains($topic['section'], config(Help::class)->sections);
        }
    }

    public function testContents(): void
    {
        $html = '<h2 id="a">First <em>one</em></h2><p>x</p><h2 class="x" id="b">Second</h2><h3 id="c">no</h3>';

        $this->assertSame([['id' => 'a', 'title' => 'First one'], ['id' => 'b', 'title' => 'Second']], HelpGuide::contents($html));
    }
}
