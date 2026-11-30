<?php
/**
 * Admin: create, edit, publish, and unpublish learning resources.
 * Protected by requireAdmin() on every GET and POST request.
 * All state-changing actions require POST + valid CSRF token.
 */

$pageTitle = "Manage Resources | Admin";
require_once __DIR__ . '/app/bootstrap.php';
require_once APP_SERVICES . '/auth.php';
require_once APP_SERVICES . '/resources.php';

$admin = requireAdmin();
$db = getDBConnection();

$allInterests = fetchAllInterests($db);
$errors = [];

$editingId = null;
$form = [
    'title'        => '',
    'description'  => '',
    'category'     => 'tutorial',
    'url'          => '',
    'status'       => 'published',
    'interest_ids' => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = isset($_POST['resource_action']) && is_string($_POST['resource_action'])
        ? trim($_POST['resource_action'])
        : '';

    if ($action === 'publish' || $action === 'unpublish') {
        $resourceId = filter_var($_POST['resource_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($resourceId === false || $resourceId === null) {
            renderErrorPage(400, 'Invalid resource', 'A valid resource ID is required.');
        }

        $existing = fetchResourceById($db, (int)$resourceId);
        if ($existing === null) {
            renderErrorPage(404, 'Resource not found', 'The requested resource does not exist.');
        }

        $targetStatus = ($action === 'publish') ? 'published' : 'draft';
        $stmt = $db->prepare("UPDATE `resources` SET `status` = ? WHERE `id` = ?");
        $stmt->execute([$targetStatus, (int)$resourceId]);

        setFlash(
            'success',
            $targetStatus === 'published'
                ? 'Published "' . $existing['title'] . '" to the member resource library.'
                : 'Unpublished "' . $existing['title'] . '". It is now hidden as a draft.'
        );
        redirect('admin_resources.php');
    }

    if ($action !== 'create' && $action !== 'update') {
        renderErrorPage(400, 'Invalid action', 'Unsupported resource management action.');
    }

    if ($action === 'update') {
        $editIdVal = filter_var($_POST['resource_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($editIdVal === false || $editIdVal === null) {
            renderErrorPage(400, 'Invalid resource', 'A valid resource ID is required to edit.');
        }
        $existing = fetchResourceById($db, (int)$editIdVal);
        if ($existing === null) {
            renderErrorPage(404, 'Resource not found', 'The requested resource does not exist.');
        }
        $editingId = (int)$editIdVal;
    }

    $validation = validateResourceInput($db, $_POST);
    $errors = $validation['errors'];
    $form = [
        'title'        => isset($_POST['title']) && is_string($_POST['title']) ? trim($_POST['title']) : '',
        'description'  => isset($_POST['description']) && is_string($_POST['description']) ? trim($_POST['description']) : '',
        'category'     => isset($_POST['category']) && is_string($_POST['category']) ? trim($_POST['category']) : 'tutorial',
        'url'          => isset($_POST['url']) && is_string($_POST['url']) ? trim($_POST['url']) : '',
        'status'       => isset($_POST['status']) && is_string($_POST['status']) ? trim($_POST['status']) : 'draft',
        'interest_ids' => $validation['data']['interest_ids'],
    ];

    if ($errors === []) {
        $data = $validation['data'];
        try {
            $db->beginTransaction();

            if ($action === 'create') {
                $ins = $db->prepare("
                    INSERT INTO `resources` (`title`, `description`, `category`, `url`, `status`, `created_by`)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $ins->execute([
                    $data['title'],
                    $data['description'],
                    $data['category'],
                    $data['url'],
                    $data['status'],
                    $admin['id'],
                ]);
                $newId = (int)$db->lastInsertId();
                saveResourceInterests($db, $newId, $data['interest_ids']);
                $db->commit();

                $msg = $data['status'] === 'published'
                    ? 'Resource "' . $data['title'] . '" published.'
                    : 'Resource "' . $data['title'] . '" saved as draft.';
                setFlash('success', $msg);
            } else {
                $upd = $db->prepare("
                    UPDATE `resources`
                    SET `title` = ?, `description` = ?, `category` = ?, `url` = ?, `status` = ?
                    WHERE `id` = ?
                ");
                $upd->execute([
                    $data['title'],
                    $data['description'],
                    $data['category'],
                    $data['url'],
                    $data['status'],
                    $editingId,
                ]);
                saveResourceInterests($db, $editingId, $data['interest_ids']);
                $db->commit();

                setFlash('success', 'Resource "' . $data['title'] . '" updated.');
            }

            redirect('admin_resources.php');
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[djangogirls admin_resources] ' . $e->getMessage());
            $errors[] = 'We could not save the resource. Please try again.';
        }
    }
} elseif (isset($_GET['edit'])) {
    $editIdVal = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editIdVal === false || $editIdVal === null) {
        renderErrorPage(400, 'Invalid resource', 'A valid resource ID is required to edit.');
    }
    $existing = fetchResourceById($db, (int)$editIdVal);
    if ($existing === null) {
        renderErrorPage(404, 'Resource not found', 'The requested resource does not exist.');
    }
    $editingId = (int)$existing['id'];
    $form = [
        'title'        => (string)$existing['title'],
        'description'  => (string)$existing['description'],
        'category'     => (string)$existing['category'],
        'url'          => (string)$existing['url'],
        'status'       => (string)$existing['status'],
        'interest_ids' => $existing['interest_ids'],
    ];
}

$resources = fetchAllResourcesForAdmin($db);
$flashes = takeFlashes();
$adminTab = 'resources';

require_once TEMPLATES_DIR . '/layout/header.php';
?>

<main id="main-content" class="section section-bg-light admin-page">
  <div class="container">
    <?php require TEMPLATES_DIR . '/layout/admin_nav.php'; ?>
    <?php require TEMPLATES_DIR . '/layout/flash.php'; ?>

    <div class="admin-grid">
      <!-- Create or Edit Resource Form -->
      <div class="dash-card">
        <div class="dash-card-header">
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('book-open', '', 18); ?></span>
            <span><?php echo $editingId !== null ? 'Edit Resource' : 'Add a Resource'; ?></span>
          </h2>
          <?php if ($editingId !== null): ?>
            <a href="admin_resources.php" class="btn btn-secondary btn-sm">Cancel Edit</a>
          <?php endif; ?>
        </div>

        <?php if (!empty($errors)): ?>
          <div class="alert alert-error" role="alert" data-resource-errors="1">
            <div>
              <strong>Please fix the following:</strong>
              <ul>
                <?php foreach ($errors as $error): ?>
                  <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <form action="admin_resources.php" method="POST" id="resourceForm">
          <?php echo csrfField(); ?>
          <input type="hidden" name="resource_action" value="<?php echo $editingId !== null ? 'update' : 'create'; ?>">
          <?php if ($editingId !== null): ?>
            <input type="hidden" name="resource_id" value="<?php echo $editingId; ?>">
          <?php endif; ?>

          <div class="form-group">
            <label for="res_title" class="form-label">Title <span class="required">*</span></label>
            <input type="text" id="res_title" name="title" class="form-input" minlength="3" maxlength="160" required value="<?php echo e($form['title']); ?>">
          </div>

          <div class="form-group">
            <label for="res_description" class="form-label">Description <span class="required">*</span></label>
            <textarea id="res_description" name="description" class="form-input" rows="3" maxlength="2000" required><?php echo e($form['description']); ?></textarea>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="res_category" class="form-label">Category <span class="required">*</span></label>
              <select id="res_category" name="category" class="form-select" required>
                <?php foreach (RESOURCE_CATEGORIES as $catKey => $catLabel): ?>
                  <option value="<?php echo e($catKey); ?>" <?php echo ($form['category'] === $catKey) ? 'selected' : ''; ?>>
                    <?php echo e($catLabel); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label for="res_status" class="form-label">Visibility <span class="required">*</span></label>
              <select id="res_status" name="status" class="form-select" required>
                <?php foreach (RESOURCE_STATUSES as $stKey => $stLabel): ?>
                  <option value="<?php echo e($stKey); ?>" <?php echo ($form['status'] === $stKey) ? 'selected' : ''; ?>>
                    <?php echo e($stLabel); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="form-group">
            <label for="res_url" class="form-label">External Link (HTTP/HTTPS) <span class="required">*</span></label>
            <input type="url" id="res_url" name="url" class="form-input" maxlength="500" placeholder="https://tutorial.djangogirls.org/en/" required value="<?php echo e($form['url']); ?>">
            <span class="form-helper">Only valid <code>http://</code> or <code>https://</code> tutorial and documentation links are allowed.</span>
          </div>

          <fieldset class="form-group" style="border: none; padding: 0;">
            <legend class="form-label">Learning Interest Tags <span class="required">*</span></legend>
            <div class="interest-checkbox-grid">
              <?php foreach ($allInterests as $interest): ?>
                <?php $checked = in_array((int)$interest['id'], $form['interest_ids'], true); ?>
                <label class="interest-checkbox-item">
                  <input type="checkbox" name="interests[]" value="<?php echo (int)$interest['id']; ?>" <?php echo $checked ? 'checked' : ''; ?>>
                  <span><?php echo e($interest['name']); ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>

          <button type="submit" class="btn btn-primary btn-block">
            <?php echo $editingId !== null ? 'Save Resource Changes' : 'Save Resource'; ?>
          </button>
        </form>
      </div>

      <!-- Resource Catalogue Management Table -->
      <div class="dash-card">
        <div class="dash-card-header">
          <h2 class="dash-card-title">
            <span style="color: var(--color-primary);"><?php echo renderIcon('folder', '', 18); ?></span>
            <span>All Resources</span>
          </h2>
          <span class="pill-badge"><?php echo count($resources); ?> total</span>
        </div>

        <?php if (empty($resources)): ?>
          <div class="empty-state">
            <p>No learning resources have been added yet. Use the Add a Resource form to publish tutorials and guides for members.</p>
          </div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Resource</th>
                  <th>Category &amp; Tags</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($resources as $res): ?>
                  <tr data-admin-resource="<?php echo (int)$res['id']; ?>" data-resource-status="<?php echo e($res['status']); ?>">
                    <td>
                      <strong><?php echo e($res['title']); ?></strong>
                      <div class="cell-sub"><?php echo e($res['description']); ?></div>
                      <?php if (isSafeHttpUrl((string)$res['url'])): ?>
                        <div class="cell-sub">
                          <a href="<?php echo e($res['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($res['url']); ?></a>
                        </div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div style="font-weight: 700; font-size: 0.82rem; color: var(--color-gray-900); margin-bottom: 6px;">
                        <?php echo e(resourceCategoryLabel((string)$res['category'])); ?>
                      </div>
                      <div class="interest-pill-list">
                        <?php foreach ($res['interests'] as $tag): ?>
                          <span class="interest-pill interest-pill-sm"><?php echo e($tag['name']); ?></span>
                        <?php endforeach; ?>
                      </div>
                    </td>
                    <td>
                      <span class="status-pill <?php echo $res['status'] === 'published' ? 'status-open' : 'status-closed'; ?>">
                        <?php echo e(resourceStatusLabel((string)$res['status'])); ?>
                      </span>
                    </td>
                    <td>
                      <div class="admin-row-actions">
                        <a href="admin_resources.php?edit=<?php echo (int)$res['id']; ?>" class="btn btn-secondary btn-sm">Edit</a>
                        <form action="admin_resources.php" method="POST" style="display: inline;">
                          <?php echo csrfField(); ?>
                          <input type="hidden" name="resource_id" value="<?php echo (int)$res['id']; ?>">
                          <?php if ($res['status'] === 'published'): ?>
                            <input type="hidden" name="resource_action" value="unpublish">
                            <button type="submit" class="btn btn-outline-primary btn-sm">Unpublish</button>
                          <?php else: ?>
                            <input type="hidden" name="resource_action" value="publish">
                            <button type="submit" class="btn btn-primary btn-sm">Publish</button>
                          <?php endif; ?>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>

<?php require_once TEMPLATES_DIR . '/layout/footer.php'; ?>
