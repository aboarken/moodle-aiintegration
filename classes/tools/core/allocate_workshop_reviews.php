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

namespace local_aiintegration\tools\core;

use local_aiintegration\auth\identity;
use local_aiintegration\execution\plan;
use local_aiintegration\execution\tool_exception;
use local_aiintegration\execution\tool_result;
use local_aiintegration\registry\write_tool;
use local_aiintegration\tools\helper;

/**
 * Tool: allocate the submissions of a workshop to reviewers at random.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class allocate_workshop_reviews extends write_tool {
    #[\Override]
    public function name(): string {
        return 'moodle_allocate_workshop_reviews';
    }

    #[\Override]
    public function title(): string {
        return 'Allocate workshop submissions to reviewers';
    }

    #[\Override]
    public function description(): string {
        return 'Allocates the submissions of a Workshop activity to reviewers at random, so that each submission is '
            . 'assessed by the given number of other participants and the work is spread as evenly as possible. Nobody is '
            . 'given their '
            . 'own submission. Allocations that exist already are kept and counted. Run it after the submission '
            . 'deadline, before or at the start of the assessment phase. Workshops that use groups are not supported; '
            . 'allocate those in Moodle. Requires permission to allocate submissions.';
    }

    #[\Override]
    public function toolset(): string {
        return 'moreactivities';
    }

    #[\Override]
    public function is_idempotent(): bool {
        return false;
    }

    #[\Override]
    public function required_capabilities(): array {
        return ['mod/workshop:allocate'];
    }

    #[\Override]
    public function input_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Course module id of the workshop.'],
                'reviews_per_submission' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'default' => 3,
                    'description' => 'How many reviewers each submission should have.'],
            ],
            'required' => ['workshop_cmid'],
            'additionalProperties' => false,
        ];
    }

    #[\Override]
    public function output_schema(): array {
        return [
            'type' => 'object',
            'properties' => [
                'workshop_cmid' => ['type' => 'integer'],
                'submissions' => ['type' => 'integer'],
                'reviewers' => ['type' => 'integer'],
                'allocations_added' => ['type' => 'integer'],
                'submissions_with_too_few_reviewers' => ['type' => 'integer',
                    'description' => 'Submissions that could not get the requested number of reviewers.'],
            ],
            'required' => ['workshop_cmid', 'submissions', 'reviewers', 'allocations_added', 'submissions_with_too_few_reviewers'],
        ];
    }

    #[\Override]
    public function plan(array $arguments, identity $identity): plan {
        [$workshop, $cm, $course, $context] = \local_aiintegration\tools\workshops::resolve(
            (int) $arguments['workshop_cmid'],
            'mod/workshop:allocate',
            'allocate submissions in this workshop'
        );
        if (groups_get_activity_groupmode($cm) != NOGROUPS) {
            throw new tool_exception('workshop_not_supported', 'This workshop uses groups, which this tool does not support. '
                . 'Allocate its submissions in Moodle.');
        }
        if ($workshop->phase >= \workshop::PHASE_EVALUATION) {
            throw new tool_exception('workshop_phase', 'Submissions can only be allocated before the evaluation phase.');
        }
        $submissions = $workshop->get_submissions();
        $reviewers = $workshop->get_potential_reviewers();
        if (!$submissions || count($reviewers) < 2) {
            throw new tool_exception('nothing_to_allocate', 'There are no submissions yet, or fewer than two people who can '
                . 'review.');
        }
        $wanted = (int) $arguments['reviews_per_submission'];
        $preview = [
            'action' => 'Allocate the ' . count($submissions) . ' submissions of the workshop "'
                . helper::plain_string($cm->name, $context) . '" at random, ' . $wanted . ' reviewers each, among '
                . count($reviewers) . ' possible reviewers.',
            'note' => 'Existing allocations are kept. Reviewers see their allocations in the assessment phase.',
        ];
        $cmid = (int) $cm->id;
        return new plan($preview, function () use ($workshop, $wanted, $cmid, $course, $context) {
            $submissions = $workshop->get_submissions();
            $reviewers = array_keys($workshop->get_potential_reviewers());
            // What is allocated already, per submission and per reviewer.
            $have = [];
            $load = array_fill_keys($reviewers, 0);
            foreach ($workshop->get_allocations() as $allocation) {
                $have[$allocation->submissionid][$allocation->reviewerid] = true;
                if (isset($load[$allocation->reviewerid])) {
                    $load[$allocation->reviewerid]++;
                }
            }
            $added = 0;
            $short = 0;
            $allocate = function (\stdClass $submission, int $reviewer) use ($workshop, &$have, &$load, &$added) {
                // The workshop's own method creates the empty assessment for the reviewer.
                $workshop->add_allocation($submission, $reviewer);
                $have[$submission->id][$reviewer] = true;
                $load[$reviewer]++;
                $added++;
            };
            $byauthor = [];
            foreach ($submissions as $submission) {
                $byauthor[(int) $submission->authorid] = $submission;
            }
            $ring = $reviewers;
            shuffle($ring);
            $everyone = !$have && count($byauthor) === count($submissions) && !array_diff($ring, array_keys($byauthor))
                && !array_diff(array_keys($byauthor), $ring);
            if ($everyone) {
                // The usual case: every reviewer has submitted and nothing is allocated yet. Put them in a random
                // circle; each person's work goes to the next ones round the circle, so everyone reviews equally many.
                $count = count($ring);
                foreach ($ring as $position => $author) {
                    for ($step = 1; $step <= min($wanted, $count - 1); $step++) {
                        $allocate($byauthor[$author], (int) $ring[($position + $step) % $count]);
                    }
                    $short += (int) ($wanted > $count - 1);
                }
            } else {
                $order = array_keys($submissions);
                shuffle($order);
                foreach ($order as $submissionid) {
                    $submission = $submissions[$submissionid];
                    $missing = $wanted - count($have[$submissionid] ?? []);
                    while ($missing > 0) {
                        // The least busy reviewer who is not the author and does not have this submission yet.
                        $candidates = array_filter($reviewers, fn($id) => $id != $submission->authorid
                            && empty($have[$submissionid][$id]));
                        if (!$candidates) {
                            break;
                        }
                        shuffle($candidates);
                        usort($candidates, fn($a, $b) => $load[$a] <=> $load[$b]);
                        $allocate($submission, (int) $candidates[0]);
                        $missing--;
                    }
                    $short += (int) ($missing > 0);
                }
            }
            return (new tool_result([
                'workshop_cmid' => $cmid,
                'submissions' => count($submissions),
                'reviewers' => count($reviewers),
                'allocations_added' => $added,
                'submissions_with_too_few_reviewers' => $short,
            ]))->with_target($context, (int) $course->id, 'course_module', $cmid);
        });
    }
}
