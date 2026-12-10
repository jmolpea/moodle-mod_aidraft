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

/**
 * Helpers shared by the tests of mod_aidraft.
 *
 * @package    mod_aidraft
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @copyright  2026 RSMAX Consulting (portions adapted from mod_criticalcoach)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/aidraft/tests/fixtures/fake_chat_provider.php');

use mod_aidraft\ai\factory;
use mod_aidraft\local\attempts;
use mod_aidraft\local\drafter;

/**
 * Sets the scripted AI up and plays attempts.
 */
class mod_aidraft_test_helper {
    /** @var string A filled-in template with the two sections the generator creates by default. */
    public const TEMPLATE = "Context\n\nThe country invests little in roads.\n\nReforms\n\nWe include a new roads law.";

    /**
     * Makes every AI call go to the scripted provider.
     */
    public static function use_fake_ai(): void {
        mod_aidraft_fake_chat_provider::reset();
        factory::set_test_provider(new mod_aidraft_fake_chat_provider());
        \mod_aidraft\rag\embeddings::set_test_embedder(null);
    }

    /**
     * Removes the scripted provider.
     */
    public static function reset(): void {
        mod_aidraft_fake_chat_provider::reset();
        factory::set_test_provider(null);
        \mod_aidraft\rag\embeddings::set_test_embedder(null);
    }

    /**
     * Does everything the AI owes in an attempt.
     *
     * @param int $attemptid Attempt id.
     * @return drafter The attempt afterwards.
     */
    public static function work(int $attemptid): drafter {
        $drafter = drafter::load($attemptid);
        while ($drafter->is_pending()) {
            $drafter->run_pending();
            $drafter = drafter::load($attemptid);
        }
        return $drafter;
    }

    /**
     * Takes an attempt whose template was just uploaded to the review of its first draft.
     *
     * @param int $attemptid Attempt id.
     * @param string $explanation Explanation given to every question about decisions.
     * @return drafter The attempt in review.
     */
    public static function draft(int $attemptid, string $explanation = 'Because it unlocks the other reforms.'): drafter {
        $drafter = drafter::load($attemptid);
        if ($drafter->attempt()->phase === attempts::PHASE_CONFIRM) {
            $drafter->confirm();
        }
        $drafter = self::work($attemptid);
        if ($drafter->attempt()->phase === attempts::PHASE_DECISIONS) {
            $texts = [];
            foreach ($drafter->decisions() as $decision) {
                $texts[(int)$decision->questionnumber] = $explanation;
            }
            $drafter->submit_explanations($texts);
            $drafter = self::work($attemptid);
        }
        return $drafter;
    }

    /**
     * Path of a file of the fixtures.
     *
     * @param string $name File name.
     * @return string
     */
    public static function fixture(string $name): string {
        global $CFG;
        return $CFG->dirroot . '/mod/aidraft/tests/fixtures/' . $name;
    }
}
