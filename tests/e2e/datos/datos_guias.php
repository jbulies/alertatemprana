<?php
// Datos de prueba permanentes: profesor guía de la Brigada 1.1 (y profesor de MET) y jefe de Primer Año (idempotente).
define('CLI_SCRIPT', true);
require(getenv('AT_MOODLE_CONFIG') ?: __DIR__ . '/../../../../../config.php');
require_once(__DIR__ . '/comun.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/lib/enrollib.php');
\core\session\manager::set_user(get_admin());
use local_alertatemprana\local\guides;

function usuario(string $username, string $first, string $last): int {
    global $DB, $CFG;
    if ($id = $DB->get_field('user', 'id', ['username' => $username])) {
        return (int) $id;
    }
    return (int) user_create_user((object) ['username' => $username, 'password' => at_password('AT_TEACHER_PASS'), 'firstname' => $first,
        'lastname' => $last, 'email' => $username . '@example.com', 'auth' => 'manual', 'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id, 'lang' => 'es'], true, false);
}
function profesor(int $uid, int $courseid): void {
    global $DB;
    $plugin = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
    $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
    $plugin->enrol_user($instance, $uid, $role);
}
$guia = usuario('guia', 'Gustavo', 'Guía Prueba');
$jefe = usuario('jefeanio', 'Juana', 'Jefa de Año');
profesor($guia, 3);
profesor($jefe, 4);
$b11 = (int) $DB->get_field('cohort', 'id', ['idnumber' => 'BRIGADA_1_1']);
$y1 = (int) $DB->get_field('course_categories', 'id', ['idnumber' => 'PRIMER_ANIO']);
$start = make_timestamp(2026, 9, 1);
if (!$DB->record_exists('local_alertatemprana_guide', ['userid' => $guia, 'cohortid' => $b11])) {
    guides::assign(guides::ROLE_GUIDE, $b11, $guia, $start, 0, false);
}
if (!$DB->record_exists('local_alertatemprana_guide', ['userid' => $jefe, 'categoryid' => $y1, 'role' => 'coordinator'])) {
    guides::assign(guides::ROLE_COORDINATOR, $y1, $jefe, $start, 0, false);
}
foreach ($DB->get_records('local_alertatemprana_guide') as $a) {
    echo "$a->role user=$a->userid name=$a->name start=" . userdate($a->timestart, '%d/%m/%Y') . " end=$a->timeend\n";
}