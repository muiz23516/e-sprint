<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(true);
$pageTitle = 'Change Password';
$required = (int)$user['must_change_password'] === 1;
include __DIR__ . '/includes/layout_header.php';
?>
<?= page_heading('ACCOUNT SECURITY','Change password',$required ? 'Set a new password before continuing to your workspace.' : 'Update your account password.') ?>
<div class="settings-layout"><div class="settings-nav"><button class="active" type="button"><?= icon('key-round') ?> Password</button><a href="settings.php?tab=profile"><?= icon('user-round') ?> My profile</a></div>
<div class="settings-panel" style="max-width:680px"><h3><?= $required?'First login password setup':'Update password' ?></h3><p>Use a strong password that is not shared with another service.</p>
<form method="post" action="actions.php" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="change_password">
<div class="field-group"><label>Current / temporary password <em>*</em></label><input class="field-input" type="password" name="current_password" required autocomplete="current-password"></div>
<div class="field-group"><label>New password <em>*</em></label><input class="field-input" type="password" name="new_password" minlength="12" required autocomplete="new-password"><span class="field-hint">At least 12 characters are required.</span></div>
<div class="field-group"><label>Confirm new password <em>*</em></label><input class="field-input" type="password" name="confirm_password" minlength="12" required autocomplete="new-password"></div>
<div class="notice-box">For security, your password is stored as a one-way password hash. It cannot be viewed by the HOD or other users.</div>
<div class="modal-footer" style="justify-content:flex-start;padding:14px 0;border:0"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Save new password</button><?php if(!$required): ?><a class="btn btn-secondary" href="settings.php?tab=profile">Cancel</a><?php endif; ?></div></form></div></div>
<?php include __DIR__ . '/includes/layout_footer.php'; ?>
