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

namespace local_aiintegration\tools\modules;

/**
 * The activity types whose settings the tools can create and edit.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class handlers {
    /**
     * All handlers, keyed by module type.
     *
     * @return handler[]
     */
    public static function all(): array {
        $handlers = [];
        $all = [new page(), new url(), new label(), new resource(), new folder(), new assign(), new forum(), new quiz(),
            new book(), new choice(), new glossary(), new lesson(), new feedback(), new data(), new wiki(), new workshop(),
            new h5pactivity(), new scorm(), new imscp()];
        foreach ($all as $handler) {
            $handlers[$handler->type()] = $handler;
        }
        return $handlers;
    }

    /**
     * The handler of a module type.
     *
     * @param string $type Module type.
     * @return handler|null Null when the type has no handler.
     */
    public static function for_type(string $type): ?handler {
        return self::all()[$type] ?? null;
    }
}
