<?php require __DIR__.'/includes/bootstrap.php';$user=require_login();$pageTitle='Quick Guide';$activePage='dashboard';include __DIR__.'/includes/layout_header.php'; ?>
<?= page_heading('HELP & SUPPORT','Quick guide','A practical guide to the e-SPRINT modules, project lifecycle and approval responsibilities.') ?>
<div class="settings-panel">
  <h3>Understand the three roles</h3>
  <div class="user-row"><div><strong>Head of Department (HOD)</strong><small>System administrator; manages PMO accounts and portfolio, reviews task progress and approves official schedule baselines.</small></div><span class="role-label">Control</span></div>
  <div class="user-row"><div><strong>Project Manager (PM)</strong><small>Manages assigned project scopes, tasks, owners and schedule; reviews PE progress submissions and submits own task progress to the HOD.</small></div><span class="role-label">Manage</span></div>
  <div class="user-row"><div><strong>Project Executive (PE)</strong><small>Works on assigned tasks, submits progress, updates milestones, reports material issues/risks and records important communication outcomes. Can update only corrective actions assigned to them.</small></div><span class="role-label">Execute</span></div>
  <h3>Core modules</h3>
  <ul>
    <li><strong>Dashboard:</strong> project portfolio, progress, pending reviews, issues and upcoming work.</li>
    <li><strong>Projects Register:</strong> project master information, team ownership, priority and status.</li>
    <li><strong>Milestones:</strong> named deliverables, owners, due dates and review. Approving a submitted kick-off milestone can automatically generate the lifecycle and Gantt timeline.</li>
    <li><strong>Progress Tracking:</strong> project phase → main scope → task hierarchy, weighted progress review and Gantt timeline.</li>
    <li><strong>Project Control Centre:</strong> Issues &amp; Blockers, Action Register, Risk Register, Decisions &amp; Dependencies and Communication Log. Use it for problems requiring accountability or a follow-up, not for every routine WhatsApp message.</li>
    <li><strong>Documents &amp; Evidence:</strong> browse accessible projects as folders, open a project repository, view the latest upload, search documents and filter by PDF, Word, Excel/CSV, PowerPoint, images or text files.</li>
  </ul>
  <h3>Use Project Control Centre</h3>
  <ol>
    <li>Log an issue only when it affects delivery or needs a decision, escalation or corrective action. Link it to the relevant task when possible.</li>
    <li>PM/HOD create an Action Register item with one owner, clear expected outcome and due date. The owner records progress and an update note. PE completion is verified by PM/HOD before the action is closed.</li>
    <li>Record potential problems in the Risk Register before they happen. Probability and impact use a 1–5 scale; the score is probability × impact. If the risk occurs, PM/HOD can convert it into an issue.</li>
    <li>Use Decisions &amp; Dependencies for outstanding approvals or information. Record who the response is required from and the date it is needed.</li>
    <li>Use Communication Log to capture the important outcome of WhatsApp, calls, email and meetings. When you add a next action, enter a follow-up date; e-SPRINT creates a linked action automatically.</li>
    <li>HOD/PM have management and verification rights for their projects. PEs can report issues/risks, log communication outcomes and update their own assigned actions.</li>
  </ol>
  <h3>Use Documents &amp; Evidence</h3>
  <ol>
    <li>Open Documents &amp; Evidence. The landing page shows project folders for the projects available to your role and assignment.</li>
    <li>Select a project folder to open its repository. The newest uploaded document appears at the top, followed by the full document list.</li>
    <li>Use the search field to find a document by name, original filename, category or notes. Use the file-type filter to narrow the list to PDF, Word, Excel/CSV, PowerPoint, images or text files.</li>
    <li>To upload, select Upload document, choose the project folder, enter the document name and category, attach the file, and optionally add a note. The note is included in the project-team upload notification.</li>
    <li>Open or download a file from its document card. HOD and the assigned PM can also delete documents in their project; PEs can upload and download documents.</li>
  </ol>
  <h3>Generate a project timeline</h3>
  <ol>
    <li>Create a project and assign its PM and PEs.</li>
    <li>Create a kick-off milestone and submit it for review. When the PM/HOD approves it, e-SPRINT creates seven standard lifecycle phases and a draft schedule. Alternatively, the PM/HOD can open Progress Tracking and enter the actual completed kick-off date manually.</li>
    <li>Review the generated phases, main scopes and tasks. Adjust the suggested work, owners, weights, durations, dates and finish-to-start dependencies to fit the project.</li>
    <li>The HOD approves the schedule baseline. Later plan changes are marked as forecast revisions and need a new HOD baseline approval.</li>
  </ol>
  <h3>Submit and review task progress</h3>
  <ol>
    <li>PE selects a task assigned to them, enters its total completion percentage and provides remarks/evidence reference.</li>
    <li>PM reviews PE submissions. PM submits their own task progress to the HOD for review.</li>
    <li>Only approved task completion is included in the weighted main-scope, phase and project progress.</li>
  </ol>
  <div class="notice-box">Project Control alerts are generated by the page-open scan and, when configured, the daily Windows Task Scheduler job. Generated project dates use Monday–Friday working days. Public holidays are not automatically excluded in this version. The default seven-phase lifecycle is an editable starting template; PMs should review and customise scopes and tasks before HOD baseline approval.</div>
</div>
<?php include __DIR__.'/includes/layout_footer.php'; ?>
