<?php
/**
 * Admin sub-navigation partial. Expects $adminTab ('workshops' | 'attendance' | 'reports').
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
$adminTab = $adminTab ?? '';
$adminTitles = [
    'users'      => 'Manage Members',
    'workshops'  => 'Manage Workshops',
    'attendance' => 'Workshop Roster & Attendance',
    'resources'  => 'Manage Resources',
    'community'  => 'Community & Mentors',
    'reports'    => 'Engagement & Participation Report',
];
$adminHeading = $adminTitles[$adminTab] ?? 'Administration';
?>
<div class="admin-subnav">
  <div>
    <span class="section-eyebrow">Administrator</span>
    <h1 class="admin-title"><?php echo e($adminHeading); ?></h1>
  </div>
  <nav class="admin-subnav-links" aria-label="Admin navigation">
    <a href="admin_users.php" class="btn btn-sm <?php echo $adminTab === 'users' ? 'btn-primary' : 'btn-secondary'; ?>">Members</a>
    <a href="admin_workshops.php" class="btn btn-sm <?php echo in_array($adminTab, ['workshops', 'attendance'], true) ? 'btn-primary' : 'btn-secondary'; ?>">Workshops</a>
    <a href="admin_resources.php" class="btn btn-sm <?php echo $adminTab === 'resources' ? 'btn-primary' : 'btn-secondary'; ?>">Resources</a>
    <a href="admin_community.php" class="btn btn-sm <?php echo $adminTab === 'community' ? 'btn-primary' : 'btn-secondary'; ?>">Community</a>
    <a href="admin_reports.php" class="btn btn-sm <?php echo $adminTab === 'reports' ? 'btn-primary' : 'btn-secondary'; ?>">Reports</a>
  </nav>
</div>
