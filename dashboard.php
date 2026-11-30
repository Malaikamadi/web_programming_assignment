<?php
/**
 * Member Dashboard
 * Real workshop registrations, attendance-based progress, personalised resource
 * recommendations, member-only resource library, and profile management.
 */

$pageTitle = "Member Dashboard | Django Girls Sierra Leone";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/workshops.php';
require_once APP_SERVICES . '/profile.php';
require_once APP_SERVICES . '/resources.php';
require_once APP_SERVICES . '/community.php';
require_once APP_SERVICES . '/curriculum.php';
require_once TEMPLATES_DIR . '/layout/icons.php';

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

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<div class="member-dashboard-layout" data-initial-tab="<?php echo e($initialTab); ?>">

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


    <?php require TEMPLATES_DIR . '/dashboard/overview.php'; ?>
    <?php require TEMPLATES_DIR . '/dashboard/workshops.php'; ?>
    <?php require TEMPLATES_DIR . '/dashboard/resources.php'; ?>
    <?php require TEMPLATES_DIR . '/dashboard/profile.php'; ?>
    <?php require TEMPLATES_DIR . '/dashboard/curriculum.php'; ?>
    <?php require TEMPLATES_DIR . '/dashboard/community.php'; ?>

  </main>

</div>

<script src="assets/js/dashboard.js" defer></script>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
