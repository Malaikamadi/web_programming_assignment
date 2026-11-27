<?php
/**
 * Member Dashboard
 * Real workshop registrations, attendance-based progress, personalised resource
 * recommendations, member-only resource library, and profile management.
 */

$pageTitle = "Member Dashboard | Django Girls Sierra Leone";
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/workshops.php';
require_once __DIR__ . '/includes/profile.php';
require_once __DIR__ . '/includes/resources.php';
require_once __DIR__ . '/includes/community.php';
require_once __DIR__ . '/includes/curriculum.php';
require_once __DIR__ . '/includes/icons.php';

// Strict server-side authentication check
$authUser = requireMember();
$db = getDBConnection();

$userId = $authUser['id'];
$stmt = $db->prepare("SELECT * FROM `users` WHERE `id` = ? LIMIT 1");
$stmt->execute([$userId]);
$userData = $stmt->fetch();

if (!$userData) {
    redirect('logout.php');
}

// Saved member data
$rawFullName = (string)$userData['full_name'];
$fullName = e($rawFullName);
$username = e($userData['username']);
$email = e($userData['email']);
$rawPhone = (string)($userData['phone'] ?? '');
$phone = $rawPhone !== '' ? e($rawPhone) : 'Not provided';
$rawBio = (string)($userData['bio'] ?? '');
$track = e($userData['track']);
$experienceLevel = e($userData['experience_level']);
$role = e(ucfirst((string)$userData['role']));
$joinedDate = date('F j, Y', strtotime((string)$userData['created_at']));
$lastLogin = $userData['last_login'] ? date('M j, Y - g:i A', strtotime((string)$userData['last_login'])) : 'Current active session';
$initials = e(memberInitials($rawFullName));
$memberAvatarUrl = avatarUrl($userData['avatar_filename'] ?? null);
$hasAvatar = $memberAvatarUrl !== null;

// Learning interests
$allInterests = fetchAllInterests($db);
$memberInterests = fetchMemberInterests($db, $userId);
$savedInterestIds = array_map(static fn(array $row): int => (int)$row['id'], $memberInterests);

// Sticky validation state after a failed profile edit submission
$profileErrors = $_SESSION['profile_errors'] ?? [];
$profileOld = $_SESSION['profile_old'] ?? null;
unset($_SESSION['profile_errors'], $_SESSION['profile_old']);

$formFullName = is_array($profileOld) && isset($profileOld['full_name']) ? (string)$profileOld['full_name'] : $rawFullName;
$formPhone = is_array($profileOld) && isset($profileOld['phone']) ? (string)$profileOld['phone'] : $rawPhone;
$formBio = is_array($profileOld) && isset($profileOld['bio']) ? (string)$profileOld['bio'] : $rawBio;
$formInterestIds = is_array($profileOld) && isset($profileOld['interest_ids']) && is_array($profileOld['interest_ids'])
    ? array_map('intval', $profileOld['interest_ids'])
    : $savedInterestIds;

// Real workshop and participation data
$openWorkshops = fetchOpenWorkshops($db, $userId);
$myRegistrations = fetchMemberRegistrations($db, $userId);
$participation = fetchMemberParticipationCounts($db, $userId);
$attendancePercent = $participation['total'] > 0
    ? (int)round(($participation['attended'] / $participation['total']) * 100)
    : 0;

// Real bootcamp curriculum & per-member completion progress (separate from workshop attendance)
$curriculumModules = fetchMemberCurriculumModules($db, $userId);
$curriculumProgress = summarizeCurriculumProgress($curriculumModules);

$nextRegistered = null;
foreach (array_reverse($myRegistrations) as $reg) {
    if ((int)$reg['is_future'] === 1 && ($reg['workshop_status'] ?? '') !== WORKSHOP_STATUS_CANCELLED) {
        $nextRegistered = $reg;
        break;
    }
}

$flashes = takeFlashes();
$isMemberAdmin = isAdmin($authUser);

// Resource library filters & personalised recommendations
$filterCategory = isset($_GET['resource_category']) && is_string($_GET['resource_category'])
    ? trim($_GET['resource_category'])
    : '';
if ($filterCategory !== '' && !array_key_exists($filterCategory, RESOURCE_CATEGORIES)) {
    $filterCategory = '';
}

$validInterestSlugs = array_map(static fn(array $i): string => (string)$i['slug'], $allInterests);
$filterInterest = isset($_GET['resource_interest']) && is_string($_GET['resource_interest'])
    ? trim($_GET['resource_interest'])
    : '';
if ($filterInterest !== '' && !in_array($filterInterest, $validInterestSlugs, true)) {
    $filterInterest = '';
}

// Community forum & mentorship state (private requests scoped strictly to current user)
$threadErrors = $_SESSION['thread_errors'] ?? [];
$threadOld = $_SESSION['thread_old'] ?? [];
unset($_SESSION['thread_errors'], $_SESSION['thread_old']);

$mentorshipErrors = $_SESSION['mentorship_errors'] ?? [];
$mentorshipOld = $_SESSION['mentorship_old'] ?? [];
unset($_SESSION['mentorship_errors'], $_SESSION['mentorship_old']);

$visibleThreads = fetchVisibleThreads($db);
$visibleThreadCount = count($visibleThreads);
$activeMentors = fetchActiveMentors($db);
$myMentorProfile = fetchMentorByUserId($db, $userId);
$sentRequests = fetchSentMentorshipRequests($db, $userId);
$pendingMentorIds = fetchPendingMentorIdsForMember($db, $userId);
$mentorInbox = $myMentorProfile !== null ? fetchMentorInboxRequests($db, $userId) : [];
$pendingInboxCount = 0;
foreach ($mentorInbox as $inboxReq) {
    if ($inboxReq['status'] === 'pending') {
        $pendingInboxCount++;
    }
}

$hasResourceFilter = ($filterCategory !== '' || $filterInterest !== '');
$initialTab = !empty($profileErrors)
    ? 'tab-profile'
    : ((!empty($threadErrors) || !empty($mentorshipErrors))
        ? 'tab-community'
        : ($hasResourceFilter ? 'tab-resources' : 'tab-overview'));

$publishedResourceCount = countPublishedResources($db);
$recommended = fetchRecommendedResources($db, $userId, 4);
$libraryResources = fetchPublishedResources(
    $db,
    $filterCategory !== '' ? $filterCategory : null,
    $filterInterest !== '' ? $filterInterest : null
);

$tabMeta = [
    'tab-overview'  => ['title' => 'Member Overview',     'breadcrumb' => 'Dashboard Home'],
    'tab-workshops' => ['title' => 'Workshops & History', 'breadcrumb' => 'Browse & Participation'],
    'tab-resources' => ['title' => 'Resource Library',    'breadcrumb' => 'Curated Tutorials & Guides'],
    'tab-profile'   => ['title' => 'My Profile',          'breadcrumb' => 'Account, Photo & Interests'],
    'tab-track'     => ['title' => 'Bootcamp Curriculum', 'breadcrumb' => 'Modules & Progress'],
    'tab-community' => ['title' => 'Community & Mentorship', 'breadcrumb' => 'Discussions & Mentor Requests'],
];
$initialTitle = $tabMeta[$initialTab]['title'];
$initialBreadcrumb = $tabMeta[$initialTab]['breadcrumb'];

require_once __DIR__ . '/includes/header.php';
?>

<div class="member-dashboard-layout">

  <!-- LEFT SIDEBAR NAVIGATION -->
  <aside class="dash-sidebar" id="dashboardSidebar" aria-label="Member workspace navigation">

    <div class="sidebar-user-card">
      <div class="sidebar-avatar">
        <?php if ($hasAvatar): ?>
          <img src="<?php echo e($memberAvatarUrl); ?>" alt="<?php echo $fullName; ?>" class="avatar-img" data-sidebar-avatar="photo">
        <?php else: ?>
          <span data-sidebar-avatar="initials"><?php echo $initials; ?></span>
        <?php endif; ?>
      </div>
      <div class="sidebar-user-meta">
        <div class="sidebar-user-name" title="<?php echo $fullName; ?>"><?php echo $fullName; ?></div>
        <div class="sidebar-user-role">
          <span class="online-pulse" aria-hidden="true"></span>
          <span><?php echo $role; ?> &bull; @<?php echo $username; ?></span>
        </div>
      </div>
    </div>

    <div class="sidebar-section-title" id="workspaceNavLabel">Workspace</div>
    <ul class="sidebar-nav-list" data-tablist="workspace" role="tablist" aria-labelledby="workspaceNavLabel">
      <li role="presentation">
        <button type="button" role="tab" id="btn-tab-overview" aria-controls="tab-overview" aria-selected="<?php echo $initialTab === 'tab-overview' ? 'true' : 'false'; ?>" class="dash-nav-btn <?php echo $initialTab === 'tab-overview' ? 'active' : ''; ?>" data-tab="tab-overview">
          <span class="dash-nav-btn-inner">
            <?php echo renderIcon('dashboard', '', 18); ?>
            <span>Overview</span>
          </span>
          <span class="pill-badge"><?php echo $participation['attended']; ?> attended</span>
        </button>
      </li>
      <li role="presentation">
        <button type="button" role="tab" id="btn-tab-workshops" aria-controls="tab-workshops" aria-selected="<?php echo $initialTab === 'tab-workshops' ? 'true' : 'false'; ?>" class="dash-nav-btn <?php echo $initialTab === 'tab-workshops' ? 'active' : ''; ?>" data-tab="tab-workshops">
          <span class="dash-nav-btn-inner">
            <?php echo renderIcon('calendar', '', 18); ?>
            <span>Workshops</span>
          </span>
          <span class="pill-badge"><?php echo $participation['total']; ?></span>
        </button>
      </li>
      <li role="presentation">
        <button type="button" role="tab" id="btn-tab-resources" aria-controls="tab-resources" aria-selected="<?php echo $initialTab === 'tab-resources' ? 'true' : 'false'; ?>" class="dash-nav-btn <?php echo $initialTab === 'tab-resources' ? 'active' : ''; ?>" data-tab="tab-resources">
          <span class="dash-nav-btn-inner">
            <?php echo renderIcon('book-open', '', 18); ?>
            <span>Resource Library</span>
          </span>
          <span class="pill-badge"><?php echo $publishedResourceCount; ?></span>
        </button>
      </li>
      <li role="presentation">
        <button type="button" role="tab" id="btn-tab-profile" aria-controls="tab-profile" aria-selected="<?php echo $initialTab === 'tab-profile' ? 'true' : 'false'; ?>" class="dash-nav-btn <?php echo $initialTab === 'tab-profile' ? 'active' : ''; ?>" data-tab="tab-profile">
          <span class="dash-nav-btn-inner">
            <?php echo renderIcon('user', '', 18); ?>
            <span>My Profile</span>
          </span>
        </button>
      </li>
      <li role="presentation">
        <button type="button" role="tab" id="btn-tab-track" aria-controls="tab-track" aria-selected="<?php echo $initialTab === 'tab-track' ? 'true' : 'false'; ?>" class="dash-nav-btn <?php echo $initialTab === 'tab-track' ? 'active' : ''; ?>" data-tab="tab-track">
          <span class="dash-nav-btn-inner">
            <?php echo renderIcon('rocket', '', 18); ?>
            <span>Curriculum</span>
          </span>
          <span class="pill-badge" data-sidebar-curriculum="1"><?php echo $curriculumProgress['completed']; ?>/<?php echo $curriculumProgress['total']; ?></span>
        </button>
      </li>
      <li role="presentation">
        <button type="button" role="tab" id="btn-tab-community" aria-controls="tab-community" aria-selected="<?php echo $initialTab === 'tab-community' ? 'true' : 'false'; ?>" class="dash-nav-btn <?php echo $initialTab === 'tab-community' ? 'active' : ''; ?>" data-tab="tab-community">
          <span class="dash-nav-btn-inner">
            <?php echo renderIcon('users', '', 18); ?>
            <span>Community</span>
          </span>
          <span class="pill-badge"><?php echo $pendingInboxCount > 0 ? $pendingInboxCount . ' inbox' : $visibleThreadCount; ?></span>
        </button>
      </li>
    </ul>

    <?php if ($isMemberAdmin): ?>
      <div class="sidebar-section-title">Administration</div>
      <ul class="sidebar-nav-list">
        <li>
          <a href="admin_users.php" class="dash-nav-btn">
            <span class="dash-nav-btn-inner">
              <?php echo renderIcon('users', '', 18); ?>
              <span>Manage Members</span>
            </span>
            <?php echo renderIcon('arrow-up-right', '', 14); ?>
          </a>
        </li>
        <li>
          <a href="admin_workshops.php" class="dash-nav-btn">
            <span class="dash-nav-btn-inner">
              <?php echo renderIcon('settings', '', 18); ?>
              <span>Manage Workshops</span>
            </span>
            <?php echo renderIcon('arrow-up-right', '', 14); ?>
          </a>
        </li>
        <li>
          <a href="admin_resources.php" class="dash-nav-btn">
            <span class="dash-nav-btn-inner">
              <?php echo renderIcon('book-open', '', 18); ?>
              <span>Manage Resources</span>
            </span>
            <?php echo renderIcon('arrow-up-right', '', 14); ?>
          </a>
        </li>
        <li>
          <a href="admin_community.php" class="dash-nav-btn">
            <span class="dash-nav-btn-inner">
              <?php echo renderIcon('shield', '', 18); ?>
              <span>Community &amp; Mentors</span>
            </span>
            <?php echo renderIcon('arrow-up-right', '', 14); ?>
          </a>
        </li>
        <li>
          <a href="admin_reports.php" class="dash-nav-btn">
            <span class="dash-nav-btn-inner">
              <?php echo renderIcon('award', '', 18); ?>
              <span>Engagement Reports</span>
            </span>
            <?php echo renderIcon('arrow-up-right', '', 14); ?>
          </a>
        </li>
      </ul>
    <?php endif; ?>

    <div class="sidebar-footer">
      <a href="index.php" class="dash-nav-btn">
        <span class="dash-nav-btn-inner">
          <?php echo renderIcon('globe', '', 18); ?>
          <span>Public Home</span>
        </span>
        <?php echo renderIcon('arrow-up-right', '', 14); ?>
      </a>
      <a href="logout.php" class="dash-nav-btn" style="color: #9f1239; background: #fff1f2;">
        <span class="dash-nav-btn-inner">
          <?php echo renderIcon('log-out', '', 18); ?>
          <span>Sign Out</span>
        </span>
        <?php echo renderIcon('arrow-right', '', 14); ?>
      </a>
    </div>

  </aside>

  <!-- MAIN CONTENT AREA -->
  <main class="dash-main-content" id="main-content">

    <div class="dash-topbar">
      <div class="dash-page-title-group">
        <h1 id="currentTabTitle"><?php echo e($initialTitle); ?></h1>
        <div class="dash-page-breadcrumb">
          <span>Django Girls Sierra Leone</span>
          <span aria-hidden="true">&bull;</span>
          <span id="breadcrumbSection"><?php echo e($initialBreadcrumb); ?></span>
        </div>
      </div>

      <div class="dash-topbar-actions">
        <button type="button" class="id-badge-btn" onclick="switchDashboardTab('tab-profile')" title="View and edit your member profile">
          <?php echo renderIcon('user', '', 14); ?>
          <span>@<strong><?php echo $username; ?></strong></span>
        </button>
      </div>
    </div>

    <?php require __DIR__ . '/includes/flash.php'; ?>

    <!-- =======================================================================
         TAB PANE 1: OVERVIEW
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-overview' ? 'active' : ''; ?>" id="tab-overview" role="tabpanel" aria-labelledby="btn-tab-overview">

      <div class="overview-welcome-card">
        <div>
          <span class="sl-badge" style="margin-bottom: 8px; display: inline-block;">Freetown Chapter</span>
          <h2 style="font-size: 1.55rem; font-weight: 800; color: var(--color-gray-900); margin-bottom: 6px;">
            Welcome back, <span class="text-gradient"><?php echo $fullName; ?></span>
          </h2>
          <p style="font-size: 0.92rem; color: var(--color-gray-600); max-width: 600px;">
            <?php if ($nextRegistered !== null): ?>
              Your next registered workshop is <strong><?php echo e($nextRegistered['title']); ?></strong> on <?php echo e(workshopDateLabel($nextRegistered)); ?>.
            <?php elseif ($participation['total'] > 0): ?>
              You have registered for <?php echo $participation['total']; ?> workshop<?php echo $participation['total'] === 1 ? '' : 's'; ?> and attended <?php echo $participation['attended']; ?>.
            <?php else: ?>
              Browse upcoming workshops to reserve a seat, or update your learning interests to tailor resource recommendations.
            <?php endif; ?>
          </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
          <button type="button" class="btn btn-primary btn-sm" onclick="switchDashboardTab('tab-workshops')">
            <span>Browse Workshops</span>
            <?php echo renderIcon('arrow-right', '', 14); ?>
          </button>
          <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-resources')">
            <span>Resource Library</span>
          </button>
        </div>
      </div>

      <!-- 4 Live Database Metric Cards -->
      <div class="overview-stats-grid">
        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">WORKSHOPS ATTENDED</span>
            <div class="stat-widget-icon"><?php echo renderIcon('check-circle', '', 18); ?></div>
          </div>
          <div class="stat-widget-value" style="color: var(--color-sl-green);" data-member-stat="attended"><?php echo $participation['attended']; ?></div>
          <span class="cell-sub" style="margin-top: 4px;">
            <?php if ($participation['total'] > 0): ?>
              of <?php echo $participation['total']; ?> registered (<?php echo $participation['registered']; ?> pending, <?php echo $participation['absent']; ?> absent)
            <?php else: ?>
              No registrations yet
            <?php endif; ?>
          </span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">NEXT REGISTERED</span>
            <div class="stat-widget-icon"><?php echo renderIcon('calendar', '', 18); ?></div>
          </div>
          <?php if ($nextRegistered !== null): ?>
            <div class="stat-widget-value" style="font-size: 0.98rem;" data-member-stat="next-workshop">
              <?php echo e($nextRegistered['title']); ?>
            </div>
            <span class="cell-sub" style="color: var(--color-sl-green); font-weight: 700; margin-top: 4px;">
              <?php echo e(participationLabel($nextRegistered['status'])); ?>
            </span>
          <?php else: ?>
            <div class="stat-widget-value" style="font-size: 1rem; color: var(--color-gray-600);" data-member-stat="next-workshop">None yet</div>
            <span class="cell-sub" style="margin-top: 4px;">Register in Workshops</span>
          <?php endif; ?>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">OPEN WORKSHOPS</span>
            <div class="stat-widget-icon"><?php echo renderIcon('rocket', '', 18); ?></div>
          </div>
          <div class="stat-widget-value"><?php echo count($openWorkshops); ?></div>
          <span class="cell-sub" style="margin-top: 4px;">Accepting registrations</span>
        </div>

        <div class="stat-widget">
          <div class="stat-widget-header">
            <span class="stat-widget-label">RESOURCE LIBRARY</span>
            <div class="stat-widget-icon"><?php echo renderIcon('book-open', '', 18); ?></div>
          </div>
          <div class="stat-widget-value"><?php echo $publishedResourceCount; ?></div>
          <span class="cell-sub" style="margin-top: 4px;">
            <?php echo count($memberInterests) > 0 ? count($memberInterests) . ' saved interest' . (count($memberInterests) === 1 ? '' : 's') : 'Set interests in Profile'; ?>
          </span>
        </div>
      </div>

      <!-- Training Progress & Workshop Participation -->
      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <div>
            <h3 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('award', '', 18); ?></span>
              <span>Training Progress &amp; Participation</span>
            </h3>
            <p class="cell-sub" style="margin-top: 4px;">
              Workshop attendance and self-paced bootcamp curriculum progress are tracked separately from live database records.
            </p>
          </div>
          <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-track')">
              <span>Curriculum Modules</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-workshops')">
              <span>Full Workshop History</span>
            </button>
          </div>
        </div>

        <div class="progress-measures-grid">
          <div class="progress-summary-bar" data-progress-measure="curriculum">
            <div class="progress-summary-header">
              <span>
                <strong>Curriculum progress:</strong>
                <span data-curriculum-count="overview"><?php echo $curriculumProgress['completed']; ?> of <?php echo $curriculumProgress['total']; ?></span>
                module<?php echo $curriculumProgress['total'] === 1 ? '' : 's'; ?> completed
              </span>
              <strong data-curriculum-percent="overview">
                <?php echo $curriculumProgress['has_modules'] ? $curriculumProgress['percent'] . '%' : 'No modules available'; ?>
              </strong>
            </div>
            <div class="progress-track-bar" role="progressbar" aria-valuenow="<?php echo $curriculumProgress['percent']; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Curriculum module progress">
              <div class="progress-track-fill progress-track-fill-curriculum" style="width: <?php echo $curriculumProgress['percent']; ?>%;"></div>
            </div>
          </div>

          <div class="progress-summary-bar" data-progress-measure="workshop">
            <div class="progress-summary-header">
              <span>
                <strong>Workshop attendance:</strong>
                <span data-workshop-attendance-count="overview"><?php echo $participation['attended']; ?> attended out of <?php echo $participation['total']; ?> registered</span>
              </span>
              <strong data-workshop-attendance-percent="overview">
                <?php echo $participation['total'] > 0 ? $attendancePercent . '%' : 'No registrations yet'; ?>
              </strong>
            </div>
            <div class="progress-track-bar" role="progressbar" aria-valuenow="<?php echo $attendancePercent; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Workshop attendance progress">
              <div class="progress-track-fill" style="width: <?php echo $attendancePercent; ?>%;"></div>
            </div>
          </div>
        </div>

        <?php if (empty($myRegistrations)): ?>
          <div class="empty-state">
            <p>You have not registered for any workshops yet. Reserve a seat in an upcoming session to start tracking your participation.</p>
            <button type="button" class="btn btn-primary btn-sm" onclick="switchDashboardTab('tab-workshops')">Browse Open Workshops</button>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Workshop</th>
                  <th>Date</th>
                  <th>Location</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach (array_slice($myRegistrations, 0, 5) as $reg): ?>
                  <?php $regWorkshopStatus = (string)($reg['workshop_status'] ?? ''); ?>
                  <tr data-overview-registration="<?php echo (int)$reg['workshop_id']; ?>" data-status="<?php echo e($reg['status']); ?>" data-workshop-status="<?php echo e($regWorkshopStatus); ?>">
                    <td><strong><?php echo e($reg['title']); ?></strong></td>
                    <td><?php echo e(workshopDateLabel($reg)); ?></td>
                    <td><?php echo e($reg['location']); ?></td>
                    <td>
                      <div class="admin-row-actions">
                        <span class="status-pill status-<?php echo e($reg['status']); ?>">
                          <?php echo e(participationLabel($reg['status'])); ?>
                        </span>
                        <?php if ($regWorkshopStatus === WORKSHOP_STATUS_CANCELLED): ?>
                          <span class="status-pill status-absent">Workshop Cancelled</span>
                        <?php elseif ($regWorkshopStatus === WORKSHOP_STATUS_CLOSED): ?>
                          <span class="status-pill status-closed">Registration Closed</span>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Next Registered Workshop OR Upcoming Open Workshops -->
      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <h3 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 18); ?></span>
            <span><?php echo $nextRegistered !== null ? 'Next Upcoming Registered Workshop' : 'Upcoming Open Workshops'; ?></span>
          </h3>
          <?php if ($nextRegistered !== null): ?>
            <div class="admin-row-actions">
              <span class="status-pill status-<?php echo e($nextRegistered['status']); ?>">
                <?php echo e(participationLabel($nextRegistered['status'])); ?>
              </span>
              <?php if (($nextRegistered['workshop_status'] ?? '') === WORKSHOP_STATUS_CLOSED): ?>
                <span class="status-pill status-closed">Registration Closed</span>
              <?php endif; ?>
            </div>
          <?php elseif (!empty($openWorkshops)): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-workshops')">See All Open</button>
          <?php endif; ?>
        </div>

        <?php if ($nextRegistered !== null): ?>
          <div class="workshop-next-card">
            <div>
              <h4 style="font-size: 1.05rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 4px;">
                <?php echo e($nextRegistered['title']); ?>
              </h4>
              <div class="workshop-next-meta">
                <div><?php echo renderIcon('calendar', '', 14); ?> <strong>Date:</strong> <?php echo e(workshopDateLabel($nextRegistered)); ?></div>
                <div><?php echo renderIcon('pin', '', 14); ?> <strong>Venue:</strong> <?php echo e($nextRegistered['location']); ?></div>
                <div><?php echo renderIcon('user-check', '', 14); ?> <strong>Lead Instructor:</strong> <?php echo e($nextRegistered['instructor']); ?></div>
              </div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-workshops')">Manage Workshops</button>
          </div>
        <?php elseif (!empty($openWorkshops)): ?>
          <div class="card-grid-3">
            <?php foreach (array_slice($openWorkshops, 0, 3) as $workshop): ?>
              <div class="workshop-card" data-workshop-id="<?php echo (int)$workshop['id']; ?>">
                <span class="workshop-status-pill">
                  <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--color-sl-green);" aria-hidden="true"></span>
                  <?php echo e($workshop['status']); ?>
                </span>
                <h4 class="workshop-title"><?php echo e($workshop['title']); ?></h4>
                <div class="workshop-meta">
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 15); ?></span>
                    <strong><?php echo e(workshopDateLabel($workshop)); ?></strong>
                  </div>
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('pin', '', 15); ?></span>
                    <span><?php echo e($workshop['location']); ?></span>
                  </div>
                </div>
                <div>
                  <?php if (!empty($workshop['my_status'])): ?>
                    <span class="status-pill status-<?php echo e($workshop['my_status']); ?>">
                      <?php echo e(participationLabel($workshop['my_status'])); ?>
                    </span>
                  <?php else: ?>
                    <form action="workshop_register.php" method="POST">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="workshop_id" value="<?php echo (int)$workshop['id']; ?>">
                      <button type="submit" class="btn btn-primary btn-block btn-sm">Register for Workshop</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty-state">
            <p>There are no open upcoming workshops scheduled right now. Meanwhile, explore our curated learning tutorials.</p>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-resources')">Explore Resource Library</button>
          </div>
        <?php endif; ?>
      </div>

      <!-- Recommended for You -->
      <div class="dash-card" data-recommended-section="1" data-recommended-mode="<?php echo e($recommended['mode']); ?>">
        <div class="dash-card-header">
          <div>
            <h3 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('sparkle', '', 18); ?></span>
              <span>Recommended for You</span>
            </h3>
            <p class="cell-sub" style="margin-top: 4px;">
              <?php if ($recommended['mode'] === 'matched'): ?>
                Tailored to your saved learning interests in My Profile.
              <?php else: ?>
                Recently published tutorials &amp; guides. Select learning interests in <strong>My Profile</strong> to personalise these picks.
              <?php endif; ?>
            </p>
          </div>
          <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <?php if ($recommended['mode'] !== 'matched'): ?>
              <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-profile')">Choose Interests</button>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-resources')">Browse Library</button>
          </div>
        </div>

        <?php if (empty($recommended['items'])): ?>
          <div class="empty-state">
            <p>No published learning resources are available yet. Set your learning interests now so recommendations appear as soon as guides are published.</p>
            <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-profile')">Set Learning Interests</button>
          </div>
        <?php else: ?>
          <div class="resource-grid">
            <?php foreach ($recommended['items'] as $res): ?>
              <div class="resource-card" data-recommended-resource="<?php echo (int)$res['id']; ?>">
                <div style="font-size: 0.75rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">
                  <?php echo e(resourceCategoryLabel((string)$res['category'])); ?>
                </div>
                <h4 style="font-size: 1.05rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 8px;">
                  <?php echo e($res['title']); ?>
                </h4>
                <p style="font-size: 0.86rem; color: var(--color-gray-600); margin-bottom: 12px; flex-grow: 1;">
                  <?php echo e($res['description']); ?>
                </p>
                <?php if (!empty($res['interests'])): ?>
                  <div class="interest-pill-list" style="margin-bottom: 14px;">
                    <?php foreach ($res['interests'] as $tag): ?>
                      <span class="interest-pill interest-pill-sm"><?php echo e($tag['name']); ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <?php if (isSafeHttpUrl((string)$res['url'])): ?>
                  <a href="<?php echo e($res['url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                    <span>Open Resource</span>
                    <?php echo renderIcon('arrow-up-right', '', 14); ?>
                  </a>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- =======================================================================
         TAB PANE 2: WORKSHOPS (HISTORY & BROWSE)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-workshops' ? 'active' : ''; ?>" id="tab-workshops" role="tabpanel" aria-labelledby="btn-tab-workshops">

      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('check-circle', '', 18); ?></span>
              <span>My Registration &amp; Attendance History</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Total registered: <strong><?php echo $participation['total']; ?></strong> &bull;
              Attended: <strong><?php echo $participation['attended']; ?></strong> &bull;
              Absent: <strong><?php echo $participation['absent']; ?></strong>
            </p>
          </div>
          <span class="pill-badge"><?php echo $participation['attended']; ?> attended</span>
        </div>

        <?php if (empty($myRegistrations)): ?>
          <div class="empty-state">
            <p>You have no workshop registrations yet. Choose an open session below to register.</p>
            <a href="#open-workshops-catalogue" class="btn btn-secondary btn-sm">View Open Workshops Below</a>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Workshop</th>
                  <th>Date</th>
                  <th>Instructor</th>
                  <th>Registered On</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($myRegistrations as $reg): ?>
                  <?php $regWorkshopStatus = (string)($reg['workshop_status'] ?? ''); ?>
                  <tr data-member-registration="<?php echo (int)$reg['workshop_id']; ?>" data-status="<?php echo e($reg['status']); ?>" data-workshop-status="<?php echo e($regWorkshopStatus); ?>">
                    <td>
                      <strong><?php echo e($reg['title']); ?></strong>
                      <div class="cell-sub"><?php echo e($reg['location']); ?></div>
                    </td>
                    <td><?php echo e(workshopDateLabel($reg)); ?></td>
                    <td><?php echo e($reg['instructor']); ?></td>
                    <td>
                      <?php echo e(date('M j, Y', strtotime((string)$reg['registered_at']))); ?>
                      <?php if (!empty($reg['status_updated_at'])): ?>
                        <div class="cell-sub">Updated <?php echo e(date('M j, Y', strtotime((string)$reg['status_updated_at']))); ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div class="admin-row-actions">
                        <span class="status-pill status-<?php echo e($reg['status']); ?>">
                          <?php echo e(participationLabel($reg['status'])); ?>
                        </span>
                        <?php if ($regWorkshopStatus === WORKSHOP_STATUS_CANCELLED): ?>
                          <span class="status-pill status-absent">Workshop Cancelled</span>
                        <?php elseif ($regWorkshopStatus === WORKSHOP_STATUS_CLOSED): ?>
                          <span class="status-pill status-closed">Registration Closed</span>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="dash-card" id="open-workshops-catalogue">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 18); ?></span>
              <span>Upcoming Open Workshops</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Register directly with one click. Duplicate registrations are automatically prevented.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($openWorkshops); ?> open</span>
        </div>

        <?php if (empty($openWorkshops)): ?>
          <div class="empty-state">
            <p>No open upcoming workshops are scheduled at the moment.</p>
            <?php if ($isMemberAdmin): ?>
              <a href="admin_workshops.php" class="btn btn-primary btn-sm">Publish a Workshop</a>
            <?php else: ?>
              <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-resources')">Browse Resource Library</button>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="card-grid-3">
            <?php foreach ($openWorkshops as $workshop): ?>
              <div class="workshop-card" data-open-workshop="<?php echo (int)$workshop['id']; ?>">
                <span class="workshop-status-pill">
                  <span style="width: 7px; height: 7px; border-radius: 50%; background: var(--color-sl-green);" aria-hidden="true"></span>
                  <?php echo e($workshop['status']); ?>
                </span>
                <h3 class="workshop-title"><?php echo e($workshop['title']); ?></h3>
                <p style="font-size: 0.88rem; color: var(--color-gray-600); margin-bottom: 14px; flex-grow: 1;">
                  <?php echo e($workshop['description']); ?>
                </p>
                <div class="workshop-meta">
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('calendar', '', 15); ?></span>
                    <strong><?php echo e(workshopDateLabel($workshop)); ?></strong>
                  </div>
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('pin', '', 15); ?></span>
                    <span><?php echo e($workshop['location']); ?></span>
                  </div>
                  <div class="meta-row">
                    <span style="color: var(--color-primary);"><?php echo renderIcon('user-check', '', 15); ?></span>
                    <span>Lead: <?php echo e($workshop['instructor']); ?></span>
                  </div>
                </div>
                <div>
                  <?php if (!empty($workshop['my_status'])): ?>
                    <span class="status-pill status-<?php echo e($workshop['my_status']); ?>">
                      <?php echo e(participationLabel($workshop['my_status'])); ?>
                    </span>
                  <?php else: ?>
                    <form action="workshop_register.php" method="POST">
                      <?php echo csrfField(); ?>
                      <input type="hidden" name="workshop_id" value="<?php echo (int)$workshop['id']; ?>">
                      <button type="submit" class="btn btn-primary btn-block btn-sm">
                        <span>Register for Workshop</span>
                        <?php echo renderIcon('arrow-right', '', 13); ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- =======================================================================
         TAB PANE 3: RESOURCE LIBRARY (MEMBER-ONLY, LIVE DB)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-resources' ? 'active' : ''; ?>" id="tab-resources" role="tabpanel" aria-labelledby="btn-tab-resources" data-library-section="1">

      <div class="dash-card" style="margin-bottom: 24px;">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('book-open', '', 18); ?></span>
              <span>Member Resource Library</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Browse curated tutorials, guides, and reference materials published for Django Girls Sierra Leone members.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($libraryResources); ?> shown</span>
        </div>

        <form action="dashboard.php#resources" method="GET" class="resource-filter-bar" id="resourceFilterForm">
          <div class="resource-filter-field">
            <label for="filter_interest" class="form-label">Filter by Interest</label>
            <select id="filter_interest" name="resource_interest" class="form-select">
              <option value="">All Learning Interests</option>
              <?php foreach ($allInterests as $interest): ?>
                <option value="<?php echo e($interest['slug']); ?>" <?php echo ($filterInterest === (string)$interest['slug']) ? 'selected' : ''; ?>>
                  <?php echo e($interest['name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="resource-filter-field">
            <label for="filter_category" class="form-label">Filter by Category</label>
            <select id="filter_category" name="resource_category" class="form-select">
              <option value="">All Categories</option>
              <?php foreach (RESOURCE_CATEGORIES as $catKey => $catLabel): ?>
                <option value="<?php echo e($catKey); ?>" <?php echo ($filterCategory === $catKey) ? 'selected' : ''; ?>>
                  <?php echo e($catLabel); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="resource-filter-actions">
            <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
            <?php if ($hasResourceFilter): ?>
              <a href="dashboard.php#resources" class="btn btn-secondary btn-sm">Clear Filters</a>
            <?php endif; ?>
          </div>
        </form>
      </div>

      <?php if (empty($libraryResources)): ?>
        <div class="dash-card">
          <div class="empty-state">
            <?php if ($hasResourceFilter): ?>
              <p>No published resources match your selected filters.</p>
              <a href="dashboard.php#resources" class="btn btn-primary btn-sm">Show All Published Resources</a>
            <?php else: ?>
              <p>No learning resources have been published yet.</p>
              <?php if ($isMemberAdmin): ?>
                <a href="admin_resources.php" class="btn btn-primary btn-sm">Add First Resource</a>
              <?php else: ?>
                <button type="button" class="btn btn-secondary btn-sm" onclick="switchDashboardTab('tab-profile')">Update Learning Interests</button>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
      <?php else: ?>
        <div class="resource-grid">
          <?php foreach ($libraryResources as $res): ?>
            <div class="resource-card" data-library-resource="<?php echo (int)$res['id']; ?>">
              <div style="font-size: 0.75rem; font-weight: 800; color: var(--color-primary); text-transform: uppercase; margin-bottom: 6px;">
                <?php echo e(resourceCategoryLabel((string)$res['category'])); ?>
              </div>
              <h3 style="font-size: 1.08rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 8px;">
                <?php echo e($res['title']); ?>
              </h3>
              <p style="font-size: 0.86rem; color: var(--color-gray-600); margin-bottom: 14px; flex-grow: 1;">
                <?php echo e($res['description']); ?>
              </p>
              <?php if (!empty($res['interests'])): ?>
                <div class="interest-pill-list" style="margin-bottom: 16px;">
                  <?php foreach ($res['interests'] as $tag): ?>
                    <span class="interest-pill interest-pill-sm" data-tag-slug="<?php echo e($tag['slug']); ?>">
                      <?php echo e($tag['name']); ?>
                    </span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if (isSafeHttpUrl((string)$res['url'])): ?>
                <a href="<?php echo e($res['url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm">
                  <span>Open Resource</span>
                  <?php echo renderIcon('arrow-up-right', '', 14); ?>
                </a>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    </div>

    <!-- =======================================================================
         TAB PANE 4: MY PROFILE (SIMPLIFIED OVERVIEW + PHOTO + EDIT)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-profile' ? 'active' : ''; ?>" id="tab-profile" role="tabpanel" aria-labelledby="btn-tab-profile">

      <!-- Saved Member Profile Summary -->
      <div class="profile-card-large">
        <div class="profile-card-top">
          <div class="profile-avatar-large">
            <?php if ($hasAvatar): ?>
              <img src="<?php echo e($memberAvatarUrl); ?>" alt="<?php echo $fullName; ?>" class="avatar-img" data-profile-avatar="photo">
            <?php else: ?>
              <span data-profile-avatar="initials"><?php echo $initials; ?></span>
            <?php endif; ?>
          </div>
          <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 4px; flex-wrap: wrap;">
              <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--color-gray-900);" data-profile-field="full_name"><?php echo $fullName; ?></h2>
              <span class="sl-badge"><?php echo $role; ?></span>
            </div>
            <p style="font-size: 0.88rem; color: var(--color-gray-600);">
              @<?php echo $username; ?> &bull; Member since <?php echo e($joinedDate); ?>
            </p>
            <div class="profile-bio-box" data-profile-field="bio">
              <?php if ($rawBio !== ''): ?>
                <?php echo nl2br(e($rawBio)); ?>
              <?php else: ?>
                <span style="color: var(--color-gray-500); font-style: italic;">No bio added yet. Add a short introduction below.</span>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <div style="margin-bottom: 22px;">
          <h3 style="font-size: 0.98rem; font-weight: 700; color: var(--color-gray-900); margin-bottom: 10px;">
            Saved Learning Interests
          </h3>
          <div class="interest-pill-list" data-profile-field="interests">
            <?php if (!empty($memberInterests)): ?>
              <?php foreach ($memberInterests as $interest): ?>
                <span class="interest-pill" data-interest-slug="<?php echo e($interest['slug']); ?>">
                  <?php echo e($interest['name']); ?>
                </span>
              <?php endforeach; ?>
            <?php else: ?>
              <span style="font-size: 0.86rem; color: var(--color-gray-500);">None selected yet — choose topics below to personalise Recommended for You.</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="profile-detail-list">
          <div class="profile-item">
            <div class="profile-label">Email Address</div>
            <div class="profile-value"><?php echo $email; ?></div>
          </div>

          <div class="profile-item">
            <div class="profile-label">Phone Contact</div>
            <div class="profile-value" data-profile-field="phone"><?php echo $phone; ?></div>
          </div>

          <div class="profile-item">
            <div class="profile-label">Preferred Track</div>
            <div class="profile-value" style="color: var(--color-primary);"><?php echo $track; ?></div>
          </div>

          <div class="profile-item">
            <div class="profile-label">Experience Level</div>
            <div class="profile-value"><?php echo $experienceLevel; ?></div>
          </div>

          <div class="profile-item">
            <div class="profile-label">Last Login</div>
            <div class="profile-value"><?php echo e($lastLogin); ?></div>
          </div>

          <div class="profile-item">
            <div class="profile-label">Workshops Attended</div>
            <div class="profile-value"><?php echo $participation['attended']; ?> of <?php echo $participation['total']; ?> registered</div>
          </div>
        </div>
      </div>

      <!-- Manage Photo & Edit Profile Forms -->
      <div class="profile-forms-grid">

        <div class="dash-card">
          <div class="dash-card-header">
            <div>
              <h3 class="dash-card-title">
                <span style="color: var(--color-primary);"><?php echo renderIcon('user', '', 18); ?></span>
                <span>Profile Photo</span>
              </h3>
              <p class="cell-sub" style="margin-top: 4px;">
                JPEG, PNG, or WebP up to 2 MB. Initials are shown when no photo is uploaded.
              </p>
            </div>
          </div>

          <form action="profile_avatar.php" method="POST" enctype="multipart/form-data" id="avatarUploadForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="avatar_action" value="upload">

            <div class="form-group">
              <label for="avatar_file" class="form-label">
                <?php echo $hasAvatar ? 'Replace current photo' : 'Upload a profile photo'; ?>
              </label>
              <input
                type="file"
                id="avatar_file"
                name="avatar"
                class="form-input"
                accept="image/jpeg,image/png,image/webp"
                required
              >
              <span class="form-helper">Validated on the server. If a replacement fails, your existing photo stays intact.</span>
            </div>

            <button type="submit" class="btn btn-primary btn-sm">
              <span><?php echo $hasAvatar ? 'Replace Photo' : 'Upload Photo'; ?></span>
            </button>
          </form>

          <?php if ($hasAvatar): ?>
            <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid #fce7f3;">
              <form action="profile_avatar.php" method="POST" id="avatarRemoveForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="avatar_action" value="remove">
                <button type="submit" class="btn btn-danger btn-sm">Remove Current Photo</button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <div class="dash-card">
          <div class="dash-card-header">
            <div>
              <h3 class="dash-card-title">
                <span style="color: var(--color-primary);"><?php echo renderIcon('edit', '', 18); ?></span>
                <span>Edit Details &amp; Learning Interests</span>
              </h3>
              <p class="cell-sub" style="margin-top: 4px;">
                Changes save to your account and immediately update your resource recommendations.
              </p>
            </div>
          </div>

          <?php if (!empty($profileErrors)): ?>
            <div class="alert alert-error" role="alert" data-profile-errors="1">
              <div>
                <strong>Please fix the following:</strong>
                <ul>
                  <?php foreach ($profileErrors as $err): ?>
                    <li><?php echo e($err); ?></li>
                  <?php endforeach; ?>
                </ul>
              </div>
            </div>
          <?php endif; ?>

          <form action="profile_update.php" method="POST" id="profileEditForm">
            <?php echo csrfField(); ?>

            <div class="form-row-2">
              <div class="form-group">
                <label for="profile_full_name" class="form-label">Display Name <span class="required">*</span></label>
                <input
                  type="text"
                  id="profile_full_name"
                  name="full_name"
                  class="form-input"
                  minlength="2"
                  maxlength="120"
                  required
                  value="<?php echo e($formFullName); ?>"
                >
              </div>

              <div class="form-group">
                <label for="profile_phone" class="form-label">Phone Number</label>
                <input
                  type="tel"
                  id="profile_phone"
                  name="phone"
                  class="form-input"
                  maxlength="30"
                  placeholder="+232 76 000000"
                  value="<?php echo e($formPhone); ?>"
                >
              </div>
            </div>

            <div class="form-group">
              <label for="profile_bio" class="form-label">Short Bio</label>
              <textarea
                id="profile_bio"
                name="bio"
                class="form-input"
                rows="3"
                maxlength="<?php echo PROFILE_BIO_MAX; ?>"
                placeholder="Share your goals, coding interests, or background..."
              ><?php echo e($formBio); ?></textarea>
              <span class="form-helper">Up to <?php echo PROFILE_BIO_MAX; ?> characters.</span>
            </div>

            <fieldset class="form-group" style="border: none; padding: 0;">
              <legend class="form-label">Learning Interests</legend>
              <div class="interest-checkbox-grid">
                <?php foreach ($allInterests as $interest): ?>
                  <?php $checked = in_array((int)$interest['id'], $formInterestIds, true); ?>
                  <label class="interest-checkbox-item">
                    <input
                      type="checkbox"
                      name="interests[]"
                      value="<?php echo (int)$interest['id']; ?>"
                      <?php echo $checked ? 'checked' : ''; ?>
                    >
                    <span><?php echo e($interest['name']); ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <span class="form-helper">Used to personalise the Recommended for You section on your Overview tab.</span>
            </fieldset>

            <button type="submit" class="btn btn-primary">Save Profile Changes</button>
          </form>
        </div>

      </div>

    </div>

    <!-- =======================================================================
         TAB PANE 5: BOOTCAMP CURRICULUM (TRACKABLE PER-MEMBER PROGRESS)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-track' ? 'active' : ''; ?>" id="tab-track" role="tabpanel" aria-labelledby="btn-tab-track" data-curriculum-section="1">

      <div class="dash-card">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('rocket', '', 18); ?></span>
              <span>Bootcamp Curriculum &amp; Progress</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Track your progress across the Django Girls Sierra Leone learning pathway. Preferred track: <strong><?php echo $track; ?></strong>.
            </p>
          </div>
          <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <span class="pill-badge" data-curriculum-badge="track"><?php echo $curriculumProgress['completed']; ?> / <?php echo $curriculumProgress['total']; ?> completed</span>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="switchDashboardTab('tab-resources')">Open Resource Library</button>
          </div>
        </div>

        <div class="progress-summary-bar" data-curriculum-progress="track">
          <div class="progress-summary-header">
            <span>
              <strong>Curriculum progress:</strong>
              <span data-curriculum-count="track"><?php echo $curriculumProgress['completed']; ?> of <?php echo $curriculumProgress['total']; ?></span>
              module<?php echo $curriculumProgress['total'] === 1 ? '' : 's'; ?> completed
            </span>
            <strong data-curriculum-percent="track">
              <?php echo $curriculumProgress['has_modules'] ? $curriculumProgress['percent'] . '%' : 'No modules available'; ?>
            </strong>
          </div>
          <div class="progress-track-bar" role="progressbar" aria-valuenow="<?php echo $curriculumProgress['percent']; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Bootcamp curriculum completion">
            <div class="progress-track-fill progress-track-fill-curriculum" style="width: <?php echo $curriculumProgress['percent']; ?>%;"></div>
          </div>
        </div>

        <?php if (empty($curriculumModules)): ?>
          <div class="empty-state" data-curriculum-empty="1">
            <p>No curriculum modules are available yet. Explore curated tutorials and guides in the Resource Library in the meantime.</p>
            <button type="button" class="btn btn-primary btn-sm" onclick="switchDashboardTab('tab-resources')">Browse Resource Library</button>
          </div>
        <?php else: ?>
          <div class="curriculum-module-list">
            <?php foreach ($curriculumModules as $mod): ?>
              <?php
                $modId = (int)$mod['id'];
                $isModCompleted = !empty($mod['is_completed']);
              ?>
              <article
                class="curriculum-module-card <?php echo $isModCompleted ? 'is-completed' : ''; ?>"
                data-curriculum-module="<?php echo $modId; ?>"
                data-module-slug="<?php echo e($mod['slug']); ?>"
                data-module-completed="<?php echo $isModCompleted ? '1' : '0'; ?>"
              >
                <div class="curriculum-module-body">
                  <div class="curriculum-module-top">
                    <h3 class="curriculum-module-title"><?php echo e($mod['title']); ?></h3>
                    <div class="curriculum-module-badges">
                      <span class="pill-badge"><?php echo e($mod['stage_label']); ?></span>
                      <?php if ($isModCompleted): ?>
                        <span class="status-pill status-open">
                          <?php echo renderIcon('check', '', 12); ?>
                          <span>Completed</span>
                        </span>
                      <?php else: ?>
                        <span class="status-pill status-closed">Incomplete</span>
                      <?php endif; ?>
                    </div>
                  </div>
                  <p class="curriculum-module-desc"><?php echo e($mod['description']); ?></p>
                  <?php if ($isModCompleted && !empty($mod['completed_at'])): ?>
                    <div class="cell-sub" style="margin-top: 8px;">
                      Completed on <?php echo e(date('M j, Y', strtotime((string)$mod['completed_at']))); ?>
                    </div>
                  <?php endif; ?>
                </div>

                <div class="curriculum-module-action">
                  <form action="curriculum_progress.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="module_id" value="<?php echo $modId; ?>">
                    <input type="hidden" name="return_tab" value="track">
                    <?php if ($isModCompleted): ?>
                      <input type="hidden" name="progress_action" value="incomplete">
                      <button
                        type="submit"
                        class="btn btn-secondary btn-sm"
                        aria-label="Mark <?php echo e($mod['title']); ?> incomplete"
                      >
                        Mark incomplete
                      </button>
                    <?php else: ?>
                      <input type="hidden" name="progress_action" value="complete">
                      <button
                        type="submit"
                        class="btn btn-primary btn-sm"
                        aria-label="Mark <?php echo e($mod['title']); ?> complete"
                      >
                        Mark complete
                      </button>
                    <?php endif; ?>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- =======================================================================
         TAB PANE 6: COMMUNITY DISCUSSIONS & MENTORSHIP (LIVE DB)
         ======================================================================= -->
    <div class="tab-pane <?php echo $initialTab === 'tab-community' ? 'active' : ''; ?>" id="tab-community" role="tabpanel" aria-labelledby="btn-tab-community">

      <!-- 1. DISCUSSION FORUM -->
      <div class="dash-card" style="margin-bottom: 24px;" data-forum-section="1">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('users', '', 18); ?></span>
              <span>Community Discussions</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Ask coding questions, share workshop tips, and reply to fellow Django Girls Sierra Leone members.
            </p>
          </div>
          <span class="pill-badge" data-forum-count="<?php echo $visibleThreadCount; ?>"><?php echo $visibleThreadCount; ?> <?php echo $visibleThreadCount === 1 ? 'thread' : 'threads'; ?></span>
        </div>

        <div class="community-split-grid">
          <!-- Start a Discussion Form -->
          <div class="community-subpanel">
            <h3 style="font-size: 1rem; font-weight: 800; color: var(--color-gray-900); margin-bottom: 12px;">
              Start a Discussion
            </h3>

            <?php if (!empty($threadErrors)): ?>
              <div class="alert alert-error" role="alert" data-thread-errors="1">
                <div>
                  <strong>Please fix the following:</strong>
                  <ul>
                    <?php foreach ($threadErrors as $err): ?>
                      <li><?php echo e($err); ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              </div>
            <?php endif; ?>

            <form action="community_action.php" method="POST" id="newThreadForm">
              <?php echo csrfField(); ?>
              <input type="hidden" name="community_action" value="create_thread">

              <div class="form-group">
                <label for="thread_title" class="form-label">Topic Title <span class="required">*</span></label>
                <input
                  type="text"
                  id="thread_title"
                  name="title"
                  class="form-input"
                  minlength="<?php echo FORUM_TITLE_MIN; ?>"
                  maxlength="<?php echo FORUM_TITLE_MAX; ?>"
                  placeholder="e.g. Installing Python virtual environments on Windows"
                  required
                  value="<?php echo e(is_array($threadOld) ? ($threadOld['title'] ?? '') : ''); ?>"
                >
              </div>

              <div class="form-group">
                <label for="thread_body" class="form-label">Message <span class="required">*</span></label>
                <textarea
                  id="thread_body"
                  name="body"
                  class="form-input"
                  rows="4"
                  minlength="<?php echo FORUM_BODY_MIN; ?>"
                  maxlength="<?php echo FORUM_BODY_MAX; ?>"
                  placeholder="Describe your question or topic in plain text..."
                  required
                ><?php echo e(is_array($threadOld) ? ($threadOld['body'] ?? '') : ''); ?></textarea>
                <span class="form-helper">Plain text only (<?php echo FORUM_BODY_MIN; ?>–<?php echo FORUM_BODY_MAX; ?> characters).</span>
              </div>

              <button type="submit" class="btn btn-primary btn-block btn-sm">Post Discussion Thread</button>
            </form>
          </div>

          <!-- Discussion Thread List -->
          <div>
            <?php if (empty($visibleThreads)): ?>
              <div class="empty-state">
                <p>No discussions have been started yet. Use the form beside this panel to ask the first question.</p>
              </div>
            <?php else: ?>
              <div class="forum-thread-list">
                <?php foreach ($visibleThreads as $thread): ?>
                  <?php $rCount = (int)$thread['reply_count']; ?>
                  <article class="forum-thread-item" data-thread-row="<?php echo (int)$thread['id']; ?>" data-thread-replies="<?php echo $rCount; ?>">
                    <div class="forum-thread-top">
                      <h3 class="forum-thread-title">
                        <a href="community_thread.php?id=<?php echo (int)$thread['id']; ?>">
                          <?php echo e($thread['title']); ?>
                        </a>
                      </h3>
                      <span class="pill-badge"><?php echo $rCount; ?> <?php echo $rCount === 1 ? 'reply' : 'replies'; ?></span>
                    </div>
                    <p class="forum-thread-excerpt"><?php echo e(communityExcerpt((string)$thread['body'], 180)); ?></p>
                    <div class="forum-thread-meta">
                      <span>By <strong><?php echo e($thread['author_name']); ?></strong> &bull; <?php echo e(date('M j, Y \a\t g:i A', strtotime((string)$thread['created_at']))); ?></span>
                      <a href="community_thread.php?id=<?php echo (int)$thread['id']; ?>" class="btn btn-outline-primary btn-sm">Open Thread</a>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- 2. MENTOR INBOX (ONLY VISIBLE TO USERS WITH A MENTOR PROFILE) -->
      <?php if ($myMentorProfile !== null): ?>
        <div class="dash-card" style="margin-bottom: 24px;" data-mentor-inbox="1">
          <div class="dash-card-header">
            <div>
              <h2 class="dash-card-title">
                <span style="color: var(--color-primary);"><?php echo renderIcon('user-check', '', 18); ?></span>
                <span>My Mentor Inbox</span>
              </h2>
              <p class="cell-sub" style="margin-top: 4px;">
                Private mentorship requests assigned to you. Only you can accept or decline pending requests below.
              </p>
            </div>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
              <span class="status-pill <?php echo (int)$myMentorProfile['is_active'] === 1 ? 'status-open' : 'status-closed'; ?>">
                <?php echo (int)$myMentorProfile['is_active'] === 1 ? 'Active Mentor' : 'Inactive Mentor'; ?>
              </span>
              <span class="pill-badge"><?php echo $pendingInboxCount; ?> pending</span>
            </div>
          </div>

          <?php if (empty($mentorInbox)): ?>
            <div class="empty-state">
              <p>You have no mentorship requests assigned yet. Members can reach out to you from the Active Mentors directory below.</p>
            </div>
          <?php else: ?>
            <div class="table-scroll">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Member</th>
                    <th>Private Request Message</th>
                    <th>Status</th>
                    <th>Respond</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($mentorInbox as $req): ?>
                    <tr data-inbox-request="<?php echo (int)$req['id']; ?>" data-request-status="<?php echo e($req['status']); ?>">
                      <td>
                        <strong><?php echo e($req['member_name']); ?></strong>
                        <div class="cell-sub">@<?php echo e($req['member_username']); ?> &bull; <?php echo e($req['member_track']); ?></div>
                        <div class="cell-sub">Sent <?php echo e(date('M j, Y g:i A', strtotime((string)$req['created_at']))); ?></div>
                      </td>
                      <td>
                        <div class="forum-post-body"><?php echo nl2br(e($req['message'])); ?></div>
                      </td>
                      <td>
                        <span class="status-pill status-mentorship-<?php echo e($req['status']); ?>">
                          <?php echo e(mentorshipStatusLabel((string)$req['status'])); ?>
                        </span>
                        <?php if (!empty($req['responded_at'])): ?>
                          <div class="cell-sub"><?php echo e(date('M j, Y', strtotime((string)$req['responded_at']))); ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($req['status'] === 'pending'): ?>
                          <div class="admin-row-actions">
                            <form action="mentorship_action.php" method="POST" style="display: inline;">
                              <?php echo csrfField(); ?>
                              <input type="hidden" name="mentorship_action" value="respond_request">
                              <input type="hidden" name="request_id" value="<?php echo (int)$req['id']; ?>">
                              <input type="hidden" name="decision" value="accepted">
                              <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                            </form>
                            <form action="mentorship_action.php" method="POST" style="display: inline;">
                              <?php echo csrfField(); ?>
                              <input type="hidden" name="mentorship_action" value="respond_request">
                              <input type="hidden" name="request_id" value="<?php echo (int)$req['id']; ?>">
                              <input type="hidden" name="decision" value="declined">
                              <button type="submit" class="btn btn-danger btn-sm">Decline</button>
                            </form>
                          </div>
                        <?php else: ?>
                          <span class="cell-sub">Completed</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <!-- 3. ACTIVE MENTOR DIRECTORY -->
      <div class="dash-card" style="margin-bottom: 24px;" data-mentor-directory="1">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('heart', '', 18); ?></span>
              <span>Active Mentors Directory</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Send a short private request to an active volunteer coach. Messages are visible only to you and the mentor you choose.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($activeMentors); ?> active</span>
        </div>

        <?php if (!empty($mentorshipErrors)): ?>
          <div class="alert alert-error" role="alert" data-mentorship-errors="1">
            <div>
              <strong>Please fix the following:</strong>
              <ul>
                <?php foreach ($mentorshipErrors as $err): ?>
                  <li><?php echo e($err); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <?php if (empty($activeMentors)): ?>
          <div class="empty-state">
            <p>No active mentors are listed right now.</p>
            <?php if ($isMemberAdmin): ?>
              <a href="admin_community.php" class="btn btn-primary btn-sm">Add Mentors in Admin</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="mentor-directory-grid">
            <?php foreach ($activeMentors as $mentor): ?>
              <?php
                $mentorId = (int)$mentor['id'];
                $isSelfMentor = ((int)$mentor['user_id'] === $userId);
                $hasPendingWithMentor = in_array($mentorId, $pendingMentorIds, true);
                $oldMsg = (is_array($mentorshipOld) && (int)($mentorshipOld['mentor_id'] ?? 0) === $mentorId)
                    ? (string)($mentorshipOld['message'] ?? '')
                    : '';
              ?>
              <div class="mentor-dir-card" data-mentor-card="<?php echo $mentorId; ?>">
                <div class="mentor-dir-top">
                  <div class="mentor-avatar" style="margin-bottom: 0; flex-shrink: 0;"><?php echo e(memberInitials((string)$mentor['full_name'])); ?></div>
                  <div style="min-width: 0;">
                    <h3 style="font-size: 1.02rem; font-weight: 800; color: var(--color-gray-900);"><?php echo e($mentor['full_name']); ?></h3>
                    <div style="font-size: 0.82rem; font-weight: 700; color: var(--color-primary);"><?php echo e($mentor['specialty']); ?></div>
                  </div>
                </div>
                <p style="font-size: 0.86rem; color: var(--color-gray-600); margin-bottom: 14px; flex-grow: 1;">
                  <?php echo e($mentor['bio']); ?>
                </p>

                <?php if ($isSelfMentor): ?>
                  <span class="status-pill status-closed">Your mentor profile</span>
                <?php elseif ($hasPendingWithMentor): ?>
                  <span class="status-pill status-mentorship-pending">Pending request sent</span>
                <?php else: ?>
                  <form action="mentorship_action.php" method="POST">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="mentorship_action" value="create_request">
                    <input type="hidden" name="mentor_id" value="<?php echo $mentorId; ?>">

                    <div class="form-group" style="margin-bottom: 10px;">
                      <label for="mentor_msg_<?php echo $mentorId; ?>" class="form-label">Message to <?php echo e($mentor['full_name']); ?></label>
                      <textarea
                        id="mentor_msg_<?php echo $mentorId; ?>"
                        name="message"
                        class="form-input"
                        rows="2"
                        minlength="<?php echo MENTOR_REQUEST_MIN; ?>"
                        maxlength="<?php echo MENTOR_REQUEST_MAX; ?>"
                        placeholder="Share what topic or project you need guidance on..."
                        required
                      ><?php echo e($oldMsg); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-sm">Send Mentorship Request</button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- 4. MY SENT MENTORSHIP REQUESTS (PRIVATE TO SENDER) -->
      <div class="dash-card" data-sent-requests="1">
        <div class="dash-card-header">
          <div>
            <h2 class="dash-card-title">
              <span style="color: var(--color-primary);"><?php echo renderIcon('clock', '', 18); ?></span>
              <span>My Mentorship Requests</span>
            </h2>
            <p class="cell-sub" style="margin-top: 4px;">
              Track the status of your private requests to chapter mentors.
            </p>
          </div>
          <span class="pill-badge"><?php echo count($sentRequests); ?> sent</span>
        </div>

        <?php if (empty($sentRequests)): ?>
          <div class="empty-state">
            <p>You have not sent any mentorship requests yet. Choose an active mentor above to introduce yourself.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Mentor</th>
                  <th>Your Message</th>
                  <th>Sent</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($sentRequests as $req): ?>
                  <tr data-sent-request="<?php echo (int)$req['id']; ?>" data-request-status="<?php echo e($req['status']); ?>">
                    <td>
                      <strong><?php echo e($req['mentor_name']); ?></strong>
                      <div class="cell-sub"><?php echo e($req['mentor_specialty']); ?></div>
                    </td>
                    <td>
                      <div class="forum-post-body"><?php echo nl2br(e($req['message'])); ?></div>
                    </td>
                    <td>
                      <?php echo e(date('M j, Y', strtotime((string)$req['created_at']))); ?>
                      <?php if (!empty($req['responded_at'])): ?>
                        <div class="cell-sub">Answered <?php echo e(date('M j, Y', strtotime((string)$req['responded_at']))); ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="status-pill status-mentorship-<?php echo e($req['status']); ?>">
                        <?php echo e(mentorshipStatusLabel((string)$req['status'])); ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

    </div>

  </main>

</div>

<script>
const dashboardTabMeta = {
  'tab-overview':  { title: 'Member Overview',        breadcrumb: 'Dashboard Home' },
  'tab-workshops': { title: 'Workshops & History',    breadcrumb: 'Browse & Participation' },
  'tab-resources': { title: 'Resource Library',       breadcrumb: 'Curated Tutorials & Guides' },
  'tab-profile':   { title: 'My Profile',             breadcrumb: 'Account, Photo & Interests' },
  'tab-track':     { title: 'Bootcamp Curriculum',    breadcrumb: 'Modules & Progress' },
  'tab-community': { title: 'Community & Mentorship', breadcrumb: 'Discussions & Mentor Requests' }
};

function switchDashboardTab(tabId, focusTab) {
  document.querySelectorAll('.tab-pane').forEach(pane => {
    pane.classList.remove('active');
  });

  document.querySelectorAll('.dash-nav-btn[data-tab]').forEach(btn => {
    btn.classList.remove('active');
    btn.setAttribute('aria-selected', 'false');
  });

  const targetPane = document.getElementById(tabId);
  if (targetPane) {
    targetPane.classList.add('active');
  }

  const targetBtn = document.querySelector(`.dash-nav-btn[data-tab="${tabId}"]`);
  if (targetBtn) {
    targetBtn.classList.add('active');
    targetBtn.setAttribute('aria-selected', 'true');
    if (focusTab) {
      targetBtn.focus();
    }
  }

  if (dashboardTabMeta[tabId]) {
    document.getElementById('currentTabTitle').textContent = dashboardTabMeta[tabId].title;
    document.getElementById('breadcrumbSection').textContent = dashboardTabMeta[tabId].breadcrumb;
  }

  history.replaceState(null, null, '#' + tabId.replace('tab-', ''));
}

const tabButtons = Array.from(document.querySelectorAll('.dash-nav-btn[data-tab]'));
tabButtons.forEach((btn, idx) => {
  btn.addEventListener('click', (e) => {
    e.preventDefault();
    switchDashboardTab(btn.getAttribute('data-tab'), false);
  });

  btn.addEventListener('keydown', (e) => {
    let nextIdx = null;
    if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
      nextIdx = (idx + 1) % tabButtons.length;
    } else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
      nextIdx = (idx - 1 + tabButtons.length) % tabButtons.length;
    } else if (e.key === 'Home') {
      nextIdx = 0;
    } else if (e.key === 'End') {
      nextIdx = tabButtons.length - 1;
    }
    if (nextIdx !== null) {
      e.preventDefault();
      switchDashboardTab(tabButtons[nextIdx].getAttribute('data-tab'), true);
    }
  });
});

function syncDashboardTabFromHash(useInitialFallback) {
  const rawHash = window.location.hash.replace('#', '');
  const hashAliases = { mentors: 'community', curriculum: 'track' };
  const hash = hashAliases[rawHash] || rawHash;
  if (hash) {
    const matchingTab = 'tab-' + hash;
    if (document.getElementById(matchingTab)) {
      switchDashboardTab(matchingTab, false);
      return;
    }
  }
  if (useInitialFallback) {
    const initialTab = '<?php echo e($initialTab); ?>';
    if (initialTab !== 'tab-overview') {
      switchDashboardTab(initialTab, false);
    }
  }
}

window.addEventListener('DOMContentLoaded', () => syncDashboardTabFromHash(true));
window.addEventListener('hashchange', () => syncDashboardTabFromHash(false));
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
