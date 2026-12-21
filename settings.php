<?php
require __DIR__ . '/includes/bootstrap.php';
$user=require_login();
if (isset($_GET['cancel_wizard'])) { unset($_SESSION['staff_wizard']); redirect('settings.php?tab=users'); }
$tab=(string)($_GET['tab']??($user['role']==='hod'?'users':'profile'));
if($user['role']!=='hod')$tab='profile';
$wizard=isset($_GET['wizard'])&&$_GET['wizard']==='1';$step=max(1,min(3,(int)($_GET['step']??1)));$editId=(int)($_GET['edit']??0);
if($wizard&&$user['role']!=='hod'){http_response_code(403);exit('Only the HOD can register PMO staff.');}
if($wizard&&!isset($_SESSION['staff_wizard'])){
  $state=['id'=>0,'full_name'=>'','staff_id'=>'','email'=>'','phone'=>'','designation'=>'','department'=>setting_value('default_department','Project Management Office'),'employment_start_date'=>'','role'=>'pm','reporting_manager_id'=>'','assigned_project_ids'=>[],'account_status'=>'active','must_change_password'=>1,'admin_remarks'=>''];
  if($editId){$u=get_staff($editId);if(!$u||$u['role']==='hod'){http_response_code(403);exit('The HOD administrator account cannot be edited here.');}$state=array_merge($state,['id'=>(int)$u['id'],'full_name'=>$u['full_name'],'staff_id'=>$u['staff_id'],'email'=>$u['email'],'phone'=>$u['phone'],'designation'=>$u['designation'],'department'=>$u['department'],'employment_start_date'=>$u['employment_start_date'],'role'=>$u['role'],'reporting_manager_id'=>$u['reporting_manager_id'],'account_status'=>$u['account_status'],'must_change_password'=>(int)$u['must_change_password'],'admin_remarks'=>$u['admin_remarks']]);if($u['role']==='pm'){$q=db()->prepare('SELECT id FROM projects WHERE manager_id=?');$q->execute([$u['id']]);$state['assigned_project_ids']=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));}else{$q=db()->prepare('SELECT project_id FROM project_executives WHERE user_id=?');$q->execute([$u['id']]);$state['assigned_project_ids']=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));}}
  $_SESSION['staff_wizard']=$state;
}
$state=$_SESSION['staff_wizard']??null;
$managers=db()->query("SELECT id,full_name FROM users WHERE role='pm' AND account_status='active' ORDER BY full_name")->fetchAll();
$allProjects=db()->query('SELECT p.id,p.project_code,p.project_name,p.manager_id,u.full_name AS manager_name FROM projects p LEFT JOIN users u ON u.id=p.manager_id ORDER BY p.project_name')->fetchAll();
$staff=[];$summary=['total'=>0,'active'=>0,'inactive'=>0];
if($user['role']==='hod'){
  $staff=db()->query("SELECT u.*, (SELECT COUNT(*) FROM projects p WHERE p.manager_id=u.id) + (SELECT COUNT(*) FROM project_executives pe WHERE pe.user_id=u.id) AS assigned_count FROM users u ORDER BY (u.role='hod') DESC,u.full_name")->fetchAll();
  $summary['total']=count(array_filter($staff,fn($s)=>$s['role']!=='hod'));
  $summary['active']=count(array_filter($staff,fn($s)=>$s['role']!=='hod'&&$s['account_status']==='active'));
  $summary['inactive']=count(array_filter($staff,fn($s)=>$s['role']!=='hod'&&$s['account_status']!=='active'));
}
$pageTitle='Settings';$activePage='settings';include __DIR__.'/includes/layout_header.php';
?>
<?= page_heading('WORKSPACE CONFIGURATION','Settings','Manage access, user profiles and workspace preferences.') ?>
<div class="settings-layout"><div class="settings-nav">
<?php if($user['role']==='hod'): ?><a class="<?= $tab==='users'?'active':'' ?>" href="settings.php?tab=users"><?= icon('users') ?> User management</a><a class="<?= $tab==='system'?'active':'' ?>" href="settings.php?tab=system"><?= icon('sliders-horizontal') ?> System preferences</a><?php endif; ?>
<a class="<?= $tab==='profile'?'active':'' ?>" href="settings.php?tab=profile"><?= icon('user-round') ?> My profile</a>
</div><div>
<?php if($tab==='users'&&$user['role']==='hod'): ?>
<div class="settings-panel"><div class="user-management-heading"><div><h3>PMO staff directory</h3><p>Manage staff profiles, workspace roles and project assignments.</p></div><a class="btn btn-primary btn-small" href="settings.php?wizard=1&amp;step=1"><?= icon('user-plus') ?> Add staff</a></div>
<div class="user-directory-summary"><span><?= $summary['total'] ?> staff accounts</span><span><?= $summary['active'] ?> active</span><span><?= $summary['inactive'] ?> pending / inactive</span></div>
<?php foreach($staff as $s): $assignCount=(int)$s['assigned_count']; ?><div class="user-row user-directory-row"><div class="user-row-left"><span class="small-avatar profile-avatar-mini">
<?php if (!empty($s['profile_photo_path'])): ?>
<img src="profile_photo.php?user_id=<?= (int)$s['id'] ?>&amp;v=<?= h($s['profile_photo_path']) ?>" alt="<?= h($s['full_name']) ?>">
<?php else: ?>
<?= h(initials($s['full_name'])) ?>
<?php endif; ?>
</span><div class="user-directory-copy"><strong><?= h($s['full_name']) ?> <?= (int)$s['id']===(int)$user['id']?'<span class="muted">(You)</span>':'' ?></strong><small><?= h($s['email']) ?><?= $s['staff_id']?' · '.h($s['staff_id']):'' ?></small><span><?= h($s['designation']?:role_label($s['role'])) ?> · <?= h($s['department']) ?></span></div></div><div class="user-directory-meta"><div><span class="role-label"><?= h(role_label($s['role'])) ?></span><span class="user-account-status <?= $s['account_status']==='active'?'is-active':'is-inactive' ?>"><?= h(ucwords(str_replace('_',' ',$s['account_status']))) ?></span></div><small><?= $assignCount ?> assigned project(s)</small></div><div class="user-directory-actions"><?php if($s['role']!=='hod'): ?><a class="row-actions" title="Edit staff account" href="settings.php?wizard=1&amp;edit=<?= (int)$s['id'] ?>&amp;step=1"><?= icon('pencil') ?></a><form method="post" action="actions.php" style="display:inline" onsubmit="return confirm('Generate a new one-time temporary password for this account?')"><?= csrf_field() ?><input type="hidden" name="action" value="reset_staff_password"><input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>"><button class="row-actions" type="submit" title="Reset password"><?= icon('key-round') ?></button></form><?php else: ?><span class="system-admin-label">System admin</span><?php endif; ?></div></div><?php endforeach; ?>
<div class="notice-box">HOD is the system administrator. Staff access is determined by role and project assignment. New active accounts receive a one-time temporary password which must be changed at first login.</div></div>
<?php elseif($tab==='system'&&$user['role']==='hod'): ?>
<div class="settings-panel"><h3>System preferences</h3><p>Update PMO workspace defaults used by the system.</p><form method="post" action="actions.php"><?= csrf_field() ?><input type="hidden" name="action" value="save_preferences"><div class="field-group"><label>Organisation / workspace name</label><input class="field-input" name="organisation_name" value="<?= h(setting_value('organisation_name','Project Management Office')) ?>"></div><div class="field-group"><label>Default department / unit</label><input class="field-input" name="default_department" value="<?= h(setting_value('default_department','Project Management Office')) ?>"></div><div class="field-group"><label>Maximum document upload size (MB)</label><input class="field-input" type="number" name="max_upload_mb" min="1" max="50" value="<?= (int)setting_value('max_upload_mb',(string)app_config('upload_max_mb')) ?>"></div><div class="notice-box">Security rules, role permissions and workflow enforcement are controlled by the PHP application. Do not change permission rules directly through the browser.</div><div class="modal-footer" style="justify-content:flex-start;padding:14px 0;border:0"><button class="btn btn-primary" type="submit"><?= icon('save') ?> Save preferences</button></div></form></div>
<?php else: ?>
<div class="settings-panel"><h3>My profile</h3><p>Personal account information for the current PMO user.</p><div class="field-group"><label>Full name</label><input class="field-input" value="<?= h($user['full_name']) ?>" disabled></div><div class="field-group"><label>Staff ID</label><input class="field-input" value="<?= h($user['staff_id']??'—') ?>" disabled></div><div class="field-group"><label>Email address</label><input class="field-input" value="<?= h($user['email']) ?>" disabled></div><div class="field-group"><label>System role</label><input class="field-input" value="<?= h(role_label($user['role'])) ?>" disabled></div><form method="post" action="actions.php" enctype="multipart/form-data">
<?= csrf_field() ?>
<input type="hidden" name="action" value="update_profile">

<div class="profile-photo-card">
    <div class="profile-photo-preview">
        <?php if (!empty($user['profile_photo_path'])): ?>
            <img src="profile_photo.php?user_id=<?= (int)$user['id'] ?>&amp;v=<?= h($user['profile_photo_path']) ?>" alt="Profile picture">
        <?php else: ?>
            <span><?= h(initials($user['full_name'])) ?></span>
        <?php endif; ?>
    </div>

    <div class="profile-photo-content">
        <div class="profile-photo-heading">
            <strong>Profile Picture</strong>
            <span>Personalise your workspace account</span>
        </div>

        <label for="profilePhotoInput" class="profile-photo-label">Choose your photo</label>
        <input
            type="file"
            id="profilePhotoInput"
            name="profile_photo"
            class="profile-photo-input"
            accept="image/jpeg,image/png,image/webp"
        >
        <small class="profile-photo-hint">JPG, PNG or WEBP. Maximum size: 2 MB.</small>
    </div>
</div>

<div class="field-group"><label>Contact number</label><input class="field-input" name="phone" value="<?= h($user['phone']) ?>" placeholder="+60"></div><div class="field-group"><label>Department / unit</label><input class="field-input" value="<?= h($user['department']) ?>" disabled></div><div class="modal-footer" style="justify-content:flex-start;padding:14px 0;border:0"><button class="btn btn-primary" type="submit"><?= icon('save') ?> Save profile</button><a class="btn btn-secondary" href="change_password.php">Change password</a></div></form></div>
<?php endif; ?>
</div></div>

<?php if($wizard&&$user['role']==='hod'&&$state):
  $chosenIds=array_map('intval',$state['assigned_project_ids']??[]);
  $selectedManager=(int)($state['reporting_manager_id']??0);
  $role=$state['role']??'pm';
  $stepTitles=['Staff Profile','Role & Assignment','Review Account'];
  $statusOptions=['active'=>'Active','pending_activation'=>'Pending Activation','inactive'=>'Inactive'];
  $permissionItems=$role==='pm'?['View and manage assigned projects','Create and manage milestones','Review and approve progress submissions','Assign and monitor follow-up actions','Manage project documents and evidence']:['View assigned projects','Update milestone and deliverable status','Submit progress updates for review','Report issues and update follow-up actions','Upload project documents and evidence'];
?>
<div class="overlay user-wizard-overlay"><section class="modal" role="dialog" aria-modal="true" aria-labelledby="wizardTitle"><div class="modal-header"><div><div class="eyebrow">STAFF ONBOARDING</div><h2 id="wizardTitle"><?= $state['id']?'Update PMO staff account':'Create PMO staff account' ?></h2><p><?= $state['id']?'Update the employee profile, role and project access.':'Register a staff member and configure their PMO workspace access.' ?></p></div><a class="icon-btn" href="settings.php?cancel_wizard=1" aria-label="Close wizard"><?= icon('x') ?></a></div>
<div class="modal-body">
<div class="user-wizard-stepper"><?php foreach($stepTitles as $index=>$title): $stepNo=$index+1; ?><div class="user-wizard-step <?= $stepNo===$step?'is-current':($stepNo<$step?'is-complete':'') ?>"><span class="user-wizard-step-number"><?= $stepNo<$step?icon('check'):$stepNo ?></span><span class="user-wizard-step-copy"><strong><?= h($title) ?></strong><small><?= ['Identity and employment','Permissions and projects','Final verification'][$index] ?></small></span></div><?php endforeach; ?></div>
<?php if($step===1): ?>
<div class="user-wizard-section"><div class="user-wizard-section-heading"><div><span>01 · EMPLOYEE DETAILS</span><h3>Staff profile</h3><p>Enter the employee's identity and employment information.</p></div><span class="user-wizard-section-icon"><?= icon('user-round') ?></span></div>
<form method="post" action="actions.php" id="wizardStepForm"><?= csrf_field() ?><input type="hidden" name="action" value="wizard_step1">
<div class="form-grid"><div class="field-group"><label>Full name <em>*</em></label><input class="field-input" name="full_name" required maxlength="160" value="<?= h($state['full_name']) ?>" placeholder="Employee's full name"></div><div class="field-group"><label>Staff ID <em>*</em></label><input class="field-input" name="staff_id" required maxlength="50" value="<?= h($state['staff_id']) ?>" placeholder="e.g. PMO-2026-001"></div><div class="field-group full"><label>Official email address <em>*</em></label><input class="field-input" name="email" type="email" required maxlength="190" value="<?= h($state['email']) ?>" placeholder="name@organisation.gov.my"></div><div class="field-group"><label>Contact number</label><input class="field-input" name="phone" maxlength="40" value="<?= h($state['phone']) ?>" placeholder="+60"></div><div class="field-group"><label>Job designation <em>*</em></label><input class="field-input" name="designation" required maxlength="140" value="<?= h($state['designation']) ?>" placeholder="e.g. Senior Project Officer"></div><div class="field-group"><label>Department / Unit <em>*</em></label><input class="field-input" name="department" required maxlength="140" value="<?= h($state['department']) ?>"></div><div class="field-group"><label>Employment start date</label><input class="field-input" type="date" name="employment_start_date" value="<?= h($state['employment_start_date']) ?>"></div></div>
<div class="notice-box">Job designation describes the employee's organisational position. The e-SPRINT system role and its permissions will be configured in the next step.</div>
<div class="user-wizard-inline-actions"><a class="btn btn-quiet" href="settings.php?cancel_wizard=1">Cancel</a><button class="btn btn-primary" type="submit">Continue <?= icon('arrow-right') ?></button></div></form></div>
<?php elseif($step===2): ?>
<div class="user-wizard-section"><div class="user-wizard-section-heading"><div><span>02 · WORKSPACE ACCESS</span><h3>Role &amp; project assignment</h3><p>Choose the system role and allocate project responsibilities.</p></div><span class="user-wizard-section-icon"><?= icon('shield-check') ?></span></div>
<form method="post" action="actions.php" id="wizardStepForm"><?= csrf_field() ?><input type="hidden" name="action" value="wizard_step2">
<div class="field-group"><label>System role <em>*</em></label><select class="field-select" id="wizardRole" name="role" <?= !empty($state['id'])?'disabled':'' ?>><option value="pm" <?= $role==='pm'?'selected':'' ?>>Project Manager</option><option value="exec" <?= $role==='exec'?'selected':'' ?>>Project Executive</option></select><?php if(!empty($state['id'])): ?><input type="hidden" name="role" value="<?= h($role) ?>"><?php endif; ?><span class="field-hint">The HOD role is reserved for the system administrator. Existing staff roles are fixed after account creation to protect project ownership and reporting relationships.</span></div>
<div class="field-group" id="wizardManagerField" <?= $role==='pm'?'hidden':'' ?>><label>Reporting Project Manager <em>*</em></label><select class="field-select" id="wizardManager" name="reporting_manager_id"><option value="">Select reporting manager</option><?php foreach($managers as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $selectedManager===(int)$m['id']?'selected':'' ?>><?= h($m['full_name']) ?></option><?php endforeach; ?></select><span class="field-hint">Executives are assigned to projects owned by their reporting Project Manager.</span></div>
<div class="user-wizard-assignment-head"><div><strong>Project allocation</strong><small>Choose the projects this employee will work on or manage.</small></div><span class="user-assignment-count"><?= count($chosenIds) ?> selected</span></div>
<div class="user-project-picker" id="wizardProjectPicker">
<?php foreach($allProjects as $p): ?><label class="user-project-option wizard-project-option <?= in_array((int)$p['id'],$chosenIds,true)?'is-selected':'' ?>" data-manager="<?= (int)($p['manager_id']??0) ?>"><input type="checkbox" name="assigned_project_ids[]" value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'],$chosenIds,true)?'checked':'' ?>><span class="user-project-check"><?= icon('check') ?></span><span class="user-project-copy"><strong><?= h($p['project_code'].' · '.$p['project_name']) ?></strong><small><?= $p['manager_name']?'PM: '.h($p['manager_name']):'No Project Manager assigned' ?></small></span><span class="user-project-status"><?= h($p['project_code']) ?></span></label><?php endforeach; ?>
</div><div id="wizardProjectNote" class="user-wizard-assignment-note"><?= $role==='exec'?'Only projects assigned to the selected Project Manager can be allocated to this Executive.':'Selecting a project assigns this person as its Project Manager.' ?></div>
<div class="user-permission-preview"><div class="user-permission-heading"><strong><?= h(role_label($role)) ?> permissions</strong><small>Automatic role-based access</small></div><ul><?php foreach($permissionItems as $item): ?><li><?= icon('check-circle') ?> <?= h($item) ?></li><?php endforeach; ?></ul><div class="user-permission-note">Projects outside the selected assignment will not be visible to this account.</div></div>
<div class="user-wizard-inline-actions"><a class="btn btn-secondary" href="settings.php?wizard=1&amp;step=1<?= $state['id']?'&amp;edit='.(int)$state['id']:'' ?>"><?= icon('arrow-left') ?> Back</a><button class="btn btn-primary" type="submit">Review account <?= icon('arrow-right') ?></button></div></form></div>
<?php else: $selectedProjects=array_values(array_filter($allProjects,fn($p)=>in_array((int)$p['id'],$chosenIds,true)));$managerName='Not applicable';foreach($managers as $m)if((int)$m['id']===$selectedManager)$managerName=$m['full_name']; ?>
<div class="user-wizard-section"><div class="user-wizard-section-heading"><div><span>03 · FINAL VERIFICATION</span><h3>Review staff account</h3><p>Check the staff profile and workspace access before saving the account.</p></div><span class="user-wizard-section-icon"><?= icon('clipboard-check') ?></span></div>
<div class="user-review-card"><div class="user-review-profile"><span class="user-review-avatar"><?= h(initials($state['full_name'])) ?></span><div><strong><?= h($state['full_name']) ?></strong><small><?= h($state['designation']) ?> · <?= h($state['department']) ?></small><small><?= h($state['email']) ?> · <?= h($state['staff_id']) ?></small></div><span class="role-label"><?= h(role_label($role)) ?></span></div><div class="user-review-grid"><div><span>Contact number</span><strong><?= h($state['phone']?:'Not provided') ?></strong></div><div><span>Employment start date</span><strong><?= h($state['employment_start_date']?date_display($state['employment_start_date']):'Not provided') ?></strong></div><div><span>Reporting manager</span><strong><?= h($role==='exec'?$managerName:'Not applicable') ?></strong></div><div><span>Project allocation</span><strong><?= count($selectedProjects) ?> project(s)</strong></div></div><div class="user-review-projects"><strong>Assigned projects</strong><?php if($selectedProjects): ?><div><?php foreach($selectedProjects as $p): ?><span><?= h($p['project_code'].' · '.$p['project_name']) ?></span><?php endforeach; ?></div><?php else: ?><small>No projects assigned yet. The employee will not see project records until an assignment is made.</small><?php endif; ?></div><div class="user-review-access"><strong>Role permissions</strong><div><?php foreach($permissionItems as $item): ?><span><?= icon('check') ?> <?= h($item) ?></span><?php endforeach; ?></div></div></div>
<form method="post" action="actions.php"><?= csrf_field() ?><input type="hidden" name="action" value="wizard_save"><div class="user-wizard-account-grid"><div class="field-group"><label>Account status <em>*</em></label><select class="field-select" name="account_status"><?php foreach($statusOptions as $v=>$label): ?><option value="<?= h($v) ?>" <?= $state['account_status']===$v?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></div><div class="user-password-policy"><input type="checkbox" checked disabled><span><strong>First-login password protection</strong><small>New active accounts receive a one-time temporary password and must change it at first login. Existing active accounts retain their current password unless reset by the HOD.</small></span></div></div><div class="field-group user-wizard-notes"><label>Administrative remarks (optional)</label><textarea class="field-textarea" name="admin_remarks" placeholder="Add internal onboarding notes..."><?= h($state['admin_remarks']) ?></textarea></div><div class="user-wizard-hint"><?= icon('lock-keyhole') ?> <?= !empty($state['id'])?'Existing active accounts keep their current password. If an inactive or pending account is reactivated, a new one-time temporary password is generated and must be changed at first login.':'New active accounts receive a one-time temporary password displayed after creation. The employee must change it at first login.' ?></div><div class="user-wizard-inline-actions"><a class="btn btn-secondary" href="settings.php?wizard=1&amp;step=2<?= $state['id']?'&amp;edit='.(int)$state['id']:'' ?>"><?= icon('arrow-left') ?> Back</a><button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $state['id']?'Save account changes':'Create account' ?></button></div></form></div>
<?php endif; ?>
</div></section></div>
<?php endif; ?>
<?php include __DIR__.'/includes/layout_footer.php'; ?>
