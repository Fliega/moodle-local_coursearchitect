<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Accessibility checks.
 *
 * @package    local_coursearchitect
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

namespace local_coursearchitect\audit;

/**
 * Finds barriers in texts that can be recognised without a browser.
 */
class accessibility_scanner {
    /** @var string[] Link texts that say nothing about the target, in lower case. */
    private readonly array $vague;

    /**
     * Reads the list of vague link texts in the current language.
     */
    public function __construct() {
        $words = explode(',', \core_text::strtolower(get_string('vaguelinks', 'local_coursearchitect')));
        $this->vague = array_map('trim', $words);
    }

    /**
     * Checks all texts of a course.
     *
     * @param course_content $content The content of the course.
     * @return finding[]
     */
    public function scan(course_content $content): array {
        $findings = [];
        foreach ($content->texts() as $text) {
            foreach ($this->check($text['html']) as $rule => $detail) {
                $findings[] = new finding(
                    in_array($rule, ['alt', 'emptylink'], true) ? finding::ERROR : finding::WARNING,
                    $rule,
                    $detail,
                    $text['sectionid'],
                    $text['item'],
                    $text['url']
                );
            }
        }
        return $findings;
    }

    /**
     * Checks one HTML text.
     *
     * @param string $html The text.
     * @return array Placeholder for the message by rule.
     */
    public function check(string $html): array {
        if (!preg_match('/<(img|h[1-6]|a|table)\b/i', $html)) {
            return [];
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return array_filter(
            $this->images($document) + $this->headings($document) + $this->links($document) + $this->tables($document)
        );
    }

    /**
     * Checks alternative texts of images.
     *
     * @param \DOMDocument $document The document.
     * @return array
     */
    private function images(\DOMDocument $document): array {
        $missing = 0;
        $filenames = 0;
        foreach ($document->getElementsByTagName('img') as $image) {
            if (!$image->hasAttribute('alt')) {
                // An image that is hidden from screen readers needs none.
                $decorative = $image->getAttribute('role') === 'presentation' || $image->getAttribute('aria-hidden') === 'true';
                $missing += $decorative ? 0 : 1;
            } else if (preg_match('/^\S+\.(jpe?g|png|gif|svg|webp|bmp)$/i', trim($image->getAttribute('alt')))) {
                $filenames++;
            }
        }
        return ['alt' => $missing, 'altfilename' => $filenames];
    }

    /**
     * Checks the order of headings.
     *
     * @param \DOMDocument $document The document.
     * @return array
     */
    private function headings(\DOMDocument $document): array {
        $jump = '';
        $empty = 0;
        $last = 0;
        foreach ((new \DOMXPath($document))->query('//h1|//h2|//h3|//h4|//h5|//h6') as $heading) {
            $level = (int)substr($heading->nodeName, 1);
            if (self::label($heading) === '') {
                $empty++;
                continue;
            }
            if ($last && $level > $last + 1 && $jump === '') {
                $jump = 'h' . $last . ' > h' . $level;
            }
            $last = $level;
        }
        return ['headingjump' => $jump, 'emptyheading' => $empty];
    }

    /**
     * Checks the texts of links.
     *
     * @param \DOMDocument $document The document.
     * @return array
     */
    private function links(\DOMDocument $document): array {
        $empty = 0;
        $vague = [];
        foreach ($document->getElementsByTagName('a') as $link) {
            if (!$link->hasAttribute('href')) {
                continue;
            }
            $label = self::label($link);
            if ($label === '') {
                $empty++;
            } else if (
                in_array(rtrim(\core_text::strtolower($label), ' .!>»…'), $this->vague, true)
                || preg_match('~^(https?://|www\.)\S+$~i', $label)
            ) {
                $vague[] = shorten_text($label, 60);
            }
        }
        return ['emptylink' => $empty, 'vaguelink' => implode(', ', array_slice(array_unique($vague), 0, 5))];
    }

    /**
     * Checks for tables without header cells.
     *
     * @param \DOMDocument $document The document.
     * @return array
     */
    private function tables(\DOMDocument $document): array {
        $missing = 0;
        foreach ($document->getElementsByTagName('table') as $table) {
            if ($table->getAttribute('role') !== 'presentation' && !$table->getElementsByTagName('th')->length) {
                $missing++;
            }
        }
        return ['tableheader' => $missing];
    }

    /**
     * Returns what a screen reader announces for an element.
     *
     * @param \DOMElement $element The element.
     * @return string
     */
    private static function label(\DOMElement $element): string {
        $label = $element->getAttribute('aria-label') . $element->textContent;
        foreach ($element->getElementsByTagName('img') as $image) {
            $label .= ' ' . $image->getAttribute('alt');
        }
        $label = trim(preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $label));
        return $label !== '' ? $label : trim($element->getAttribute('title'));
    }
}
