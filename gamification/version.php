<?php
// This file is part of Moodle - http://moodle.org/

/**
 * Version details for the gamification block.
 *
 * @package    block_gamification
 * @copyright  2026 Your Name
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'block_gamification'; // Full name of the plugin (used for diagnostics)
$plugin->version   = 2026061500;           // The current plugin version (Date: YYYYMMDDXX)
$plugin->requires  = 2026040100;           // Requires a modern Moodle (5.x architecture)
$plugin->maturity  = MATURITY_ALPHA;       // Alpha phase for development
$plugin->release   = 'v0.1.0';             // Human-readable release version