<?php
/**
 * Dashboard Tab 4: Member Profile, Photo & Learning Interests.
 */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit("Forbidden\n");
}
?>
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
