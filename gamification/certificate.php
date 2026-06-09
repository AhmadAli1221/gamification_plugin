<?php
// This file is part of Moodle - http://moodle.org/
// Certificate PDF Generator for block_gamification
// Place at: /blocks/gamification/certificate.php

require_once('../../config.php');
require_login();

global $USER, $DB, $CFG, $PAGE;

$courseid = required_param('courseid', PARAM_INT);
require_sesskey();

$PAGE->set_url(new moodle_url('/blocks/gamification/certificate.php', ['courseid' => $courseid]));
$PAGE->set_context(context_system::instance());

// --- VALIDATION ---
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
$context_course = context_course::instance($courseid);

if (!is_enrolled($context_course, $USER->id)) {
    throw new \moodle_exception('accessdenied', 'admin');
}

$completion = $DB->get_record('course_completions', ['course' => $courseid, 'userid' => $USER->id]);
if (!$completion || !$completion->timecompleted) {
    redirect(
        new moodle_url('/blocks/gamification/rewards.php'),
        'This course is not yet completed. Finish the course to unlock your certificate.',
        null,
        \core\output\notification::NOTIFY_ERROR
    );
}

// --- DYNAMIC VALUES ---
$student_name = fullname($USER);
$course_name  = $course->fullname;
$date_str     = userdate($completion->timecompleted, '%B %d, %Y');
$authority    = get_config('block_gamification', 'cert_authority') ?: 'System Administrator';
$portal_name  = get_config('block_gamification', 'cert_portal')    ?: 'E-Learning Portal';

// --- PDF GENERATION via Moodle's TCPDF Wrapper ---
require_once($CFG->libdir . '/pdflib.php');

// A4 Landscape, points unit (1pt = 1/72 inch → A4 landscape = 841.89 x 595.28 pt)
$pdf = new pdf('L', 'pt', 'A4');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(0, 0, 0, true);
$pdf->SetAutoPageBreak(false, 0);
$pdf->AddPage();

$w = $pdf->getPageWidth();  // 841.89
$h = $pdf->getPageHeight(); // 595.28

// ─────────────────────────────────────────
// 1. DARK NAVY BACKGROUND
// ─────────────────────────────────────────
$pdf->SetFillColor(30, 41, 59); // #1e293b
$pdf->Rect(0, 0, $w, $h, 'F');

// ─────────────────────────────────────────
// 2. WHITE INNER PANEL
// ─────────────────────────────────────────
$pdf->SetFillColor(255, 255, 255);
$pdf->Rect(25, 25, $w - 50, $h - 50, 'F');

// ─────────────────────────────────────────
// 3. INNER DECORATIVE BORDER
// ─────────────────────────────────────────
$pdf->SetDrawColor(203, 213, 225); // #cbd5e1
$pdf->SetLineWidth(1.5);
$pdf->Rect(38, 38, $w - 76, $h - 76, 'D');

// ─────────────────────────────────────────
// 4. LEFT DARK SIDEBAR
// ─────────────────────────────────────────
$sbar_w = 195;
$pdf->SetFillColor(30, 41, 59);
$pdf->Rect(38, 38, $sbar_w, $h - 76, 'F');

// Decorative polygon accents on sidebar (solid dark variants)
$pdf->SetFillColor(51, 65, 85); // #334155
$pdf->Polygon([38, 38, 233, 178, 38, 350], 'F');
$pdf->SetFillColor(15, 23, 42); // #0f172a
$pdf->Polygon([233, 130, 70, 460, 233, 538], 'F');
$pdf->SetFillColor(51, 65, 85);
$pdf->Polygon([38, 420, 200, 559, 38, 559], 'F');

// ─────────────────────────────────────────
// 5. BOOKMARK RIBBON (top right)
// ─────────────────────────────────────────
$bx = $w - 98;
$bw = 53;
$bh = 140; // total height including v-notch
$pdf->SetFillColor(30, 41, 59);
$pdf->Rect($bx, 25, $bw, $bh, 'F');
// V-notch at bottom of bookmark
$pdf->SetFillColor(255, 255, 255);
$pdf->Polygon([
    $bx,        25 + $bh - 25,
    $bx + $bw/2, 25 + $bh,
    $bx + $bw,  25 + $bh - 25
], 'F');

// ─────────────────────────────────────────
// 6. GOLD MEDAL (overlapping bookmark area)
// ─────────────────────────────────────────
$mx = $bx + ($bw / 2);
$my = 195;

// Outer gold ring
$pdf->SetFillColor(253, 224, 71); // #fde047
$pdf->Ellipse($mx, $my, 38, 38, 0, 0, 360, 'F');
// Middle amber
$pdf->SetFillColor(245, 158, 11); // #f59e0b
$pdf->Ellipse($mx, $my, 31, 31, 0, 0, 360, 'F');
// Inner dark amber
$pdf->SetFillColor(217, 119, 6); // #d97706
$pdf->Ellipse($mx, $my, 26, 26, 0, 0, 360, 'F');
// Dashed inner ring
$pdf->SetDrawColor(255, 255, 255);
$pdf->SetLineWidth(1.5);
$pdf->SetLineStyle(['dash' => '3,3', 'color' => ['R' => 255, 'G' => 255, 'B' => 255]]);
$pdf->Ellipse($mx, $my, 22, 22, 0, 0, 360, 'D');
$pdf->SetLineStyle(['dash' => '']);
$pdf->SetLineWidth(1);
// Ribbons below medal
$pdf->SetFillColor(181, 97, 0); // darker amber
$pdf->Polygon([$mx - 20, $my + 28, $mx - 30, $my + 58, $mx, $my + 43], 'F');
$pdf->Polygon([$mx + 20, $my + 28, $mx + 30, $my + 58, $mx, $my + 43], 'F');

// ─────────────────────────────────────────
// 7. CONTENT AREA  (to the right of sidebar)
// ─────────────────────────────────────────
$cx = 38 + $sbar_w + 28;      // content start x
$cw = $w - $cx - 90;          // content width

// Title
$pdf->SetTextColor(30, 41, 59);
$pdf->SetFont('times', 'B', 28);
$pdf->SetXY($cx, 78);
$pdf->Cell($cw, 34, 'CERTIFICATE', 0, 0, 'C');
$pdf->SetXY($cx, 110);
$pdf->Cell($cw, 34, 'OF COMPLETION', 0, 0, 'C');

// Thin divider under title
$pdf->SetDrawColor(200, 200, 200);
$pdf->SetLineWidth(0.5);
$pdf->Line($cx + 60, 148, $cx + $cw - 60, 148);

// "Presented to" subheading
$pdf->SetTextColor(100, 116, 139); // #64748b
$pdf->SetFont('helvetica', '', 11);
$pdf->SetXY($cx, 155);
$pdf->Cell($cw, 20, 'This certificate is proudly presented to', 0, 0, 'C');

// Student Name
$pdf->SetTextColor(30, 41, 59);
$pdf->SetFont('times', 'BI', 30);
$pdf->SetXY($cx, 180);
$pdf->Cell($cw, 46, $student_name, 0, 0, 'C');

// Underline for name
$pdf->SetDrawColor(203, 213, 225);
$pdf->SetLineWidth(1);
$pdf->Line($cx + 40, 224, $cx + $cw - 40, 224);

// Recognition line
$pdf->SetTextColor(100, 116, 139);
$pdf->SetFont('helvetica', '', 10.5);
$pdf->SetXY($cx, 230);
$pdf->Cell($cw, 18, 'in recognition of successfully completing the academic requirements for', 0, 0, 'C');

// Course Name in blue
$pdf->SetTextColor(67, 97, 238); // #4361ee
$pdf->SetFont('times', 'B', 19);
$pdf->SetXY($cx, 252);
$pdf->MultiCell($cw, 26, $course_name, 0, 'C');
$course_end_y = $pdf->GetY();

// Underline for course
$pdf->SetDrawColor(203, 213, 225);
$pdf->SetLineWidth(1);
$pdf->Line($cx + 40, $course_end_y + 8, $cx + $cw - 40, $course_end_y + 8);

// ─────────────────────────────────────────
// 8. BOTTOM SIGNATURE SECTION
// ─────────────────────────────────────────
$sig_y   = $h - 98;
$half_cw = ($cw - 50) / 2;

// — Left: Authority signature —
$sig_lx = $cx + 5;
$pdf->SetDrawColor(148, 163, 184); // #94a3b8
$pdf->SetLineWidth(1);
$pdf->Line($sig_lx, $sig_y, $sig_lx + $half_cw, $sig_y);

$pdf->SetTextColor(30, 41, 59);
$pdf->SetFont('helvetica', 'B', 10.5);
$pdf->SetXY($sig_lx, $sig_y + 5);
$pdf->Cell($half_cw, 15, $authority, 0, 0, 'C');

$pdf->SetTextColor(100, 116, 139);
$pdf->SetFont('helvetica', '', 9.5);
$pdf->SetXY($sig_lx, $sig_y + 18);
$pdf->Cell($half_cw, 13, $portal_name, 0, 0, 'C');

// — Right: Date —
$sig_rx = $cx + $cw - $half_cw - 5;
$pdf->SetDrawColor(148, 163, 184);
$pdf->Line($sig_rx, $sig_y, $sig_rx + $half_cw, $sig_y);

$pdf->SetTextColor(30, 41, 59);
$pdf->SetFont('helvetica', 'B', 10.5);
$pdf->SetXY($sig_rx, $sig_y + 5);
$pdf->Cell($half_cw, 15, $date_str, 0, 0, 'C');

$pdf->SetTextColor(100, 116, 139);
$pdf->SetFont('helvetica', '', 9.5);
$pdf->SetXY($sig_rx, $sig_y + 18);
$pdf->Cell($half_cw, 13, 'Date of Award', 0, 0, 'C');

// ─────────────────────────────────────────
// 9. SIDEBAR VERTICAL LABEL
// ─────────────────────────────────────────
$label_y = $h / 2;
$label_x = 38 + ($sbar_w / 2);
$pdf->StartTransform();
$pdf->Rotate(90, $label_x, $label_y);
$pdf->SetTextColor(100, 116, 139); // muted slate
$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetXY($label_x - 80, $label_y - 5);
$pdf->Cell(160, 12, 'C E R T I F I E D   A C H I E V E M E N T', 0, 0, 'C');
$pdf->StopTransform();

// ─────────────────────────────────────────
// 10. OUTPUT  as PDF download
// ─────────────────────────────────────────
$safe_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $course->shortname);
$pdf->Output('Certificate_' . $safe_name . '.pdf', 'D');
exit;