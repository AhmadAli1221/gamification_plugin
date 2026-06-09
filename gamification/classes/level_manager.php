<?php
// This file is part of Moodle - http://moodle.org/

namespace block_gamification;

defined('MOODLE_INTERNAL') || die();

/**
 * Manages level calculations and tier progression based on XP.
 *
 * @package    block_gamification
 * @copyright  2026 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class level_manager {

    /**
     * The definitive tier structure based on the project blueprint.
     */
    private const TIERS = [
        ['min_xp' => 0,   'max_xp' => 100, 'name' => 'Beginner'],
        ['min_xp' => 101, 'max_xp' => 300, 'name' => 'Intermediate'],
        ['min_xp' => 301, 'max_xp' => 700, 'name' => 'Advanced'],
        ['min_xp' => 701, 'max_xp' => -1,  'name' => 'Expert'] // -1 represents infinity
    ];

    /**
     * Calculates the user's current level, tier, and progress to the next level.
     *
     * @param int $total_xp The user's current total XP.
     * @return \stdClass Object containing level data.
     */
    public static function get_level_data(int $total_xp): \stdClass {
        $result = new \stdClass();
        $result->xp = $total_xp;
        $result->level = self::calculate_numerical_level($total_xp);
        
        // Find the user's Tier
        $result->tier = 'Beginner'; // Default fallback
        $result->next_tier_xp = null;
        $result->progress_percent = 100; // Default to maxed out for Expert

        foreach (self::TIERS as $index => $tier) {
            if ($total_xp >= $tier['min_xp'] && ($tier['max_xp'] === -1 || $total_xp <= $tier['max_xp'])) {
                $result->tier = $tier['name'];
                
                // If there is a next tier, calculate the progress bar percentage
                if (isset(self::TIERS[$index + 1])) {
                    $next_tier = self::TIERS[$index + 1];
                    $result->next_tier_xp = $next_tier['min_xp'];
                    
                    $xp_in_current_tier = $total_xp - $tier['min_xp'];
                    $tier_total_range = $next_tier['min_xp'] - $tier['min_xp'];
                    
                    $result->progress_percent = round(($xp_in_current_tier / $tier_total_range) * 100);
                }
                break;
            }
        }

        return $result;
    }

    /**
     * Calculates a granular numerical level.
     * Flat scale: 1 Level for every 100 XP.
     * @param int $xp
     * @return int
     */
    private static function calculate_numerical_level(int $xp): int {
        if ($xp <= 0) {
            return 1;
        }
        return (int) floor($xp / 100) + 1;
    }
}