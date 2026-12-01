<?php

namespace PrestaFlow\Library\Pages\v9\BackOffice\Modules\CustomText;

use PrestaFlow\Library\Pages\Common\BackOffice\Page as BasePage;

/**
 * ps_customtext configuration, reached through
 * Modules\Page::openConfiguration('ps_customtext').
 *
 * One rich-text field per language (text_<id_lang>), edited in TinyMCE: the
 * page reads and writes through the editor's API so what is saved is what the
 * merchant would have typed. Saving clears the module's cache, so the home
 * page shows the new text on the next load.
 *
 * A demo run appends a marker paragraph "PrestaFlow-demo-xxxxxxxx" and removes
 * it afterwards; stripMarkers() also removes one left by an interrupted run.
 */
class Page extends BasePage
{
    public const MARKER_PREFIX = 'PrestaFlow-demo-';

    public string $pageTitle = 'Custom text block';

    public function defineSelectors()
    {
        return [
            'textField' => 'textarea[name^="text_"]',
            'saveButton' => 'button[name="saveps_customtext"]',
            'successAlert' => '.alert-success',
        ];
    }

    public static function newMarker(): string
    {
        return self::MARKER_PREFIX . bin2hex(random_bytes(4));
    }

    public static function stripMarkers(string $html): string
    {
        return (string) preg_replace('#\s*<p>\s*' . preg_quote(self::MARKER_PREFIX, '#') . '[a-z0-9]+\s*</p>#i', '', $html);
    }

    public static function withMarker(string $html, string $marker): string
    {
        return self::stripMarkers($html) . '<p>' . $marker . '</p>';
    }

    /** @return array<string, string> html per language id */
    public function getTexts(): array
    {
        $this->waitForEditors();
        $texts = $this->getPage()->evaluate(sprintf(
            '(function(){var out={};document.querySelectorAll(%s).forEach(function(t){'
            . 'var ed=window.tinymce?tinymce.get(t.id):null;'
            . 'out[t.name.substring(5)]=ed?ed.getContent():t.value;});return out;})()',
            json_encode($this->getSelector('textField'))
        ))->getReturnValue();

        return is_array($texts) ? array_map('strval', $texts) : [];
    }

    /** @param array<string|int, string> $texts html per language id */
    public function setTexts(array $texts): void
    {
        $this->waitForEditors();
        $this->getPage()->evaluate(sprintf(
            '(function(texts){Object.keys(texts).forEach(function(id){'
            . 'var t=document.querySelector(\'textarea[name="text_\'+id+\'"]\');if(!t)return;'
            . 'var ed=window.tinymce?tinymce.get(t.id):null;'
            . 'if(ed){ed.setContent(texts[id]);ed.save();}t.value=texts[id];});})(%s)',
            json_encode((object) $texts)
        ));
    }

    public function save(): bool
    {
        $this->clickAndWaitReload($this->getSelector('saveButton'));

        return $this->elementIsVisible($this->getSelector('successAlert'), 5000);
    }

    /**
     * TinyMCE replaces the textareas after the page load. Without it (editor
     * disabled), the textareas are read and written as they are.
     */
    private function waitForEditors(): void
    {
        $this->waitForJsCondition(sprintf(
            'Array.prototype.every.call(document.querySelectorAll(%s),function(t){'
            . 'var ed=window.tinymce?tinymce.get(t.id):null;return ed&&ed.initialized;})',
            json_encode($this->getSelector('textField'))
        ), 10000);
    }
}
