<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\HelpGuide;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * In-app help by role: GET help (guides the user may read), GET help/{topic} (guide page; ?panel=1 = only the
 * guide for the "?" side panel). Session only; a guide the user may not read answers 404.
 */
class Help extends BaseController
{
    /**
     * Help index: guide cards grouped by section, with a search box.
     *
     * @return string
     */
    public function index(): string
    {
        return view('help/index', ['topics' => HelpGuide::forCurrentUser(), 'sections' => config('Help')->sections]);
    }

    /**
     * One guide (full page, or the side-panel fragment with ?panel=1).
     *
     * @param string $topic Topic key.
     *
     * @return string
     */
    public function show(string $topic): string
    {
        $topics = HelpGuide::forCurrentUser();

        if (! isset($topics[$topic])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $body = view(HelpGuide::view($topic, $this->request->getLocale()), [], ['saveData' => false]);
        $data = ['topic' => $topic, 'meta' => $topics[$topic], 'body' => $body, 'contents' => HelpGuide::contents($body), 'topics' => $topics];

        return $this->request->getGet('panel') ? view('help/_panel', $data) : view('help/show', $data);
    }
}
