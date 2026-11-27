<?php
/**
 * Renders flash messages partial. Expects $flashes from takeFlashes().
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
$flashClasses = ['success' => 'alert-success', 'error' => 'alert-error', 'info' => 'alert-info'];
foreach (($flashes ?? []) as $flashType => $flashMessages):
    if (!isset($flashClasses[$flashType]) || !is_array($flashMessages)) {
        continue;
    }
    foreach ($flashMessages as $flashMessage): ?>
      <div class="alert <?php echo $flashClasses[$flashType]; ?>" role="alert" data-flash="<?php echo e($flashType); ?>">
        <div><?php echo e($flashMessage); ?></div>
      </div>
    <?php endforeach;
endforeach; ?>
