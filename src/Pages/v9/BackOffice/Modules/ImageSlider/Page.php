<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\ImageSlider;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_imageslider configuration, reached through
 * Modules\Page::openConfiguration('ps_imageslider').
 *
 * Every slide is a row of #slides with a status button (green when active,
 * red when not) whose link toggles the state. That link carries the admin
 * token, so it is followed as read, never rebuilt. The state is judged on the
 * list re-rendered after the redirect, not on the click.
 */
class Page extends BasePage
{
    public string $pageTitle = 'Image slider';

    public function defineSelectors()
    {
        return [
            'slideList' => '#slides',
            'slideRow' => '#slides .list-group-item[data-id]',
            'statusLink' => '#slides_${id} a[href*="changeStatus"]',
        ];
    }

    /** "#3 - Sample 3" (badges on the next lines) => [3, 'Sample 3']; null otherwise. */
    public static function parseSlideHeading(string $heading): ?array
    {
        $firstLine = trim(strtok(trim($heading), "\n") ?: '');
        if (!preg_match('/^#(\d+)\s*-\s*(.*)$/u', $firstLine, $m)) {
            return null;
        }

        return [(int) $m[1], trim($m[2])];
    }

    /** @param list<array{id:int,title:string,active:bool}> $slides */
    public static function pickActiveSlide(array $slides): ?array
    {
        foreach ($slides as $slide) {
            if ($slide['active']) {
                return $slide;
            }
        }

        return null;
    }

    /** @return list<array{id:int,title:string,active:bool}> */
    public function getSlides(): array
    {
        $this->elementIsVisible($this->getSelector('slideList'), 5000);
        $rows = $this->getPage()->evaluate(sprintf(
            '(function(){return Array.prototype.map.call(document.querySelectorAll(%s),function(r){'
            . 'var h=r.querySelector("h4");var s=r.querySelector(\'a[href*="changeStatus"]\');'
            . 'return {heading:h?h.innerText:"",active:!!(s&&s.classList.contains("btn-success"))};});})()',
            json_encode($this->getSelector('slideRow'))
        ))->getReturnValue();

        $slides = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $parsed = self::parseSlideHeading((string) ($row['heading'] ?? ''));
            if ($parsed !== null) {
                $slides[] = ['id' => $parsed[0], 'title' => $parsed[1], 'active' => (bool) ($row['active'] ?? false)];
            }
        }

        return $slides;
    }

    public function setSlideActive(int $id, bool $active): bool
    {
        if ($this->isSlideActive($id) === $active) {
            return true;
        }

        $href = $this->getPage()->evaluate(sprintf(
            '(function(){var e=document.querySelector(%s);return e?e.href:null;})()',
            json_encode($this->getSelector('statusLink', ['id' => $id]))
        ))->getReturnValue();
        if (!is_string($href) || $href === '') {
            return false;
        }

        $this->getPage()->navigate($href)->waitForNavigation(\HeadlessChromium\Page::DOM_CONTENT_LOADED, $this->navigationTimeout);
        $this->waitForPageLoaded();

        return $this->isSlideActive($id) === $active;
    }

    private function isSlideActive(int $id): ?bool
    {
        foreach ($this->getSlides() as $slide) {
            if ($slide['id'] === $id) {
                return $slide['active'];
            }
        }

        return null;
    }
}
