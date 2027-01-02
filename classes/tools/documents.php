<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_aiintegration\tools;

/**
 * Reading the text of office documents that are zip archives of XML: Word, PowerPoint and OpenDocument.
 *
 * Only the text is taken. Layout, images, comments and embedded objects are ignored. The archive is never
 * unpacked to disk, and no more is read from it than the limits below allow.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class documents {
    /** @var string[] File extensions that can be read. */
    public const EXTENSIONS = ['docx', 'pptx', 'odt', 'odp'];

    /** @var int Largest document that is opened, in bytes. */
    public const MAX_FILE_BYTES = 10485760;

    /** @var int Most uncompressed XML read from one document, in bytes; guards against archives that expand hugely. */
    private const MAX_XML_BYTES = 20971520;

    /** @var int Most characters of text returned. */
    public const MAX_CHARACTERS = 100000;

    /**
     * The text of a document.
     *
     * @param \stored_file $file A .docx, .pptx, .odt or .odp file.
     * @return string|null The text, or null when the file is not a readable document of its kind.
     */
    public static function text(\stored_file $file): ?string {
        $extension = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        $path = $file->copy_content_to_temp();
        if (!$path) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            @unlink($path);
            return null;
        }
        try {
            $parts = self::parts($zip, $extension);
            if (!$parts) {
                return null;
            }
            $read = 0;
            $texts = [];
            foreach ($parts as $name) {
                $stat = $zip->statName($name);
                // The size the archive declares, checked before anything is expanded.
                if (!$stat || $read + $stat['size'] > self::MAX_XML_BYTES) {
                    break;
                }
                $xml = $zip->getFromName($name, self::MAX_XML_BYTES - $read);
                if ($xml === false) {
                    continue;
                }
                $read += strlen($xml);
                $texts[] = self::xml_to_text($xml);
            }
        } finally {
            $zip->close();
            @unlink($path);
        }
        $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n\n", array_filter($texts, 'strlen'))));
        if ($text === '') {
            return null;
        }
        return clean_param(\core_text::substr($text, 0, self::MAX_CHARACTERS), PARAM_RAW);
    }

    /**
     * The names of the XML parts of a document that hold its text, in reading order.
     *
     * @param \ZipArchive $zip The opened document.
     * @param string $extension Its file extension.
     * @return string[]
     */
    private static function parts(\ZipArchive $zip, string $extension): array {
        if ($extension === 'docx') {
            return $zip->locateName('word/document.xml') !== false ? ['word/document.xml'] : [];
        }
        if ($extension === 'odt' || $extension === 'odp') {
            return $zip->locateName('content.xml') !== false ? ['content.xml'] : [];
        }
        // PowerPoint: one part per slide, numbered.
        $slides = [];
        for ($i = 0; $i < $zip->numFiles && $i < 5000; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', (string) $name, $match)) {
                $slides[(int) $match[1]] = $name;
            }
        }
        ksort($slides);
        return array_values($slides);
    }

    /**
     * Take the text out of a document part: paragraphs become lines, everything else that is markup goes.
     *
     * The XML is treated as text and never parsed, so nothing in it (entities, external references) is resolved.
     *
     * @param string $xml The XML of the part.
     * @return string
     */
    private static function xml_to_text(string $xml): string {
        // End of a paragraph, heading, line or slide text block, in the three formats.
        $xml = preg_replace('#</(w:p|a:p|text:p|text:h)>|<(w:br|a:br|text:line-break)\b[^>]*/?>#', "\n", $xml);
        $xml = preg_replace('#<(w:tab|text:tab)\b[^>]*/?>#', "\t", $xml);
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
        return trim(preg_replace('/[ \t]+\n/', "\n", $text));
    }
}
