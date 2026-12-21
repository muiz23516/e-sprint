<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$projects = visible_projects();
$projectMap = [];
foreach ($projects as $project) $projectMap[(int)$project['id']] = $project;

$projectId = max(0, (int)($_GET['project_id'] ?? 0));
$folderId = max(0, (int)($_GET['folder_id'] ?? 0));
$modal = (string)($_GET['modal'] ?? '');
$search = trim((string)($_GET['q'] ?? ''));
$fileType = strtolower(trim((string)($_GET['file_type'] ?? 'all')));
$view = strtolower(trim((string)($_GET['view'] ?? 'grid')));
if (!in_array($view, ['grid', 'list'], true)) $view = 'grid';
$previewId = max(0, (int)($_GET['preview_id'] ?? 0));
$projectSearch = trim((string)($_GET['project_q'] ?? ''));
$folderEditId = max(0, (int)($_GET['folder_edit'] ?? 0));
$documentEditId = max(0, (int)($_GET['document_edit'] ?? 0));

$fileTypeOptions = [
    'all' => 'All file types', 'pdf' => 'PDF', 'word' => 'Word',
    'excel' => 'Excel / CSV', 'powerpoint' => 'PowerPoint',
    'images' => 'Images', 'text' => 'Text',
];
$fileTypeExtensions = [
    'pdf' => ['pdf'], 'word' => ['doc', 'docx'], 'excel' => ['xls', 'xlsx', 'csv'],
    'powerpoint' => ['ppt', 'pptx'], 'images' => ['png', 'jpg', 'jpeg'], 'text' => ['txt'],
];

if ($projectId > 0 && !isset($projectMap[$projectId])) {
    http_response_code(404);
    exit('Project folder not found or you do not have access to it.');
}

$folderStats = [];
$folderLatest = [];
$totalFiles = 0;
$foldersWithFiles = 0;
if ($projects) {
    $visibleIds = array_map('intval', array_keys($projectMap));
    $placeholders = implode(',', array_fill(0, count($visibleIds), '?'));
    $countStmt = db()->prepare("SELECT project_id, COUNT(*) AS file_count FROM documents WHERE project_id IN ($placeholders) GROUP BY project_id");
    $countStmt->execute($visibleIds);
    foreach ($countStmt->fetchAll() as $row) {
        $folderStats[(int)$row['project_id']] = (int)$row['file_count'];
        $totalFiles += (int)$row['file_count'];
        $foldersWithFiles++;
    }
    $latestStmt = db()->prepare("SELECT d.project_id, d.id, d.display_name, d.original_filename, d.created_at, d.file_size, d.category FROM documents d INNER JOIN (SELECT project_id, MAX(id) AS latest_id FROM documents WHERE project_id IN ($placeholders) GROUP BY project_id) latest ON latest.latest_id=d.id");
    $latestStmt->execute($visibleIds);
    foreach ($latestStmt->fetchAll() as $row) $folderLatest[(int)$row['project_id']] = $row;
}

$documents = [];
$latestDocument = null;
$previewDocument = null;
$selectedProject = $projectId > 0 ? $projectMap[$projectId] : null;
$currentFolder = null;
$projectFolders = [];
$folderMap = [];
$childrenByParent = [];
$folderDirectDocCount = [];
$folderTotalDocCount = [];
$breadcrumbFolders = [];
$folderSelectOptions = [];
$childFolders = [];
$folderContextCount = 0;
$folderHasChildren = false;
$canManageFolders = false;
$canDeleteFolders = false;
$moveDocument = null;

if ($selectedProject) {
    require_project_access($projectId);
    $canManageFolders = in_array($user['role'], ['hod', 'pm'], true) && can_manage_project($projectId);
    // Every member who can access this project may delete an EMPTY subfolder.
    // Project-level folders are not represented in document_folders and cannot be deleted here.
    $canDeleteFolders = in_array($user['role'], ['hod', 'pm', 'exec'], true) && can_access_project($projectId);

    $folderStmt = db()->prepare('SELECT id, project_id, parent_id, folder_name, created_by, created_at, updated_at FROM document_folders WHERE project_id=? ORDER BY folder_name, id');
    $folderStmt->execute([$projectId]);
    $projectFolders = $folderStmt->fetchAll();
    foreach ($projectFolders as $folder) {
        $id = (int)$folder['id'];
        $folderMap[$id] = $folder;
        $parentKey = (int)($folder['parent_id'] ?? 0);
        $childrenByParent[$parentKey][] = $folder;
    }

    if ($folderId > 0) {
        $currentFolder = $folderMap[$folderId] ?? null;
        if (!$currentFolder) {
            http_response_code(404);
            exit('Subfolder not found in this project or you do not have access to it.');
        }
        $walk = $currentFolder;
        $guard = 0;
        while ($walk && $guard++ < 12) {
            array_unshift($breadcrumbFolders, $walk);
            $parentId = (int)($walk['parent_id'] ?? 0);
            $walk = $parentId > 0 ? ($folderMap[$parentId] ?? null) : null;
        }
    }

    $countStmt = db()->prepare('SELECT folder_id, COUNT(*) AS file_count FROM documents WHERE project_id=? GROUP BY folder_id');
    $countStmt->execute([$projectId]);
    foreach ($countStmt->fetchAll() as $row) $folderDirectDocCount[(int)($row['folder_id'] ?? 0)] = (int)$row['file_count'];

    $sumFolderDocuments = function (int $id, int $depth = 0) use (&$sumFolderDocuments, &$folderTotalDocCount, $folderDirectDocCount, $childrenByParent): int {
        if (isset($folderTotalDocCount[$id])) return $folderTotalDocCount[$id];
        if ($depth > 10) return 0;
        $count = $folderDirectDocCount[$id] ?? 0;
        foreach ($childrenByParent[$id] ?? [] as $child) $count += $sumFolderDocuments((int)$child['id'], $depth + 1);
        $folderTotalDocCount[$id] = $count;
        return $count;
    };
    foreach ($projectFolders as $folder) $sumFolderDocuments((int)$folder['id']);
    $folderContextCount = $folderId > 0 ? ($folderTotalDocCount[$folderId] ?? 0) : ($folderDirectDocCount[0] ?? 0);
    $childFolders = $childrenByParent[$folderId] ?? [];
    $folderHasChildren = count($childFolders) > 0;

    $buildFolderOptions = function (int $parentId, int $depth = 0, string $prefix = '') use (&$buildFolderOptions, &$folderSelectOptions, $childrenByParent): void {
        if ($depth > 8) return;
        foreach ($childrenByParent[$parentId] ?? [] as $folder) {
            $pathLabel = $prefix === '' ? $folder['folder_name'] : $prefix . ' / ' . $folder['folder_name'];
            $folderSelectOptions[] = ['id' => (int)$folder['id'], 'label' => $pathLabel];
            $buildFolderOptions((int)$folder['id'], $depth + 1, $pathLabel);
        }
    };
    $buildFolderOptions(0);

    $folderFilterValue = $folderId > 0 ? $folderId : null;
    $latestStmt = db()->prepare('SELECT d.*, u.full_name AS uploader_name FROM documents d JOIN users u ON u.id=d.uploaded_by WHERE d.project_id=? AND d.folder_id <=> ? ORDER BY d.created_at DESC, d.id DESC LIMIT 1');
    $latestStmt->execute([$projectId, $folderFilterValue]);
    $latestDocument = $latestStmt->fetch() ?: null;

    $sql = 'SELECT d.*, u.full_name AS uploader_name FROM documents d JOIN users u ON u.id=d.uploaded_by WHERE d.project_id=? AND d.folder_id <=> ?';
    $params = [$projectId, $folderFilterValue];
    if ($fileType !== 'all' && isset($fileTypeExtensions[$fileType])) {
        $extensions = $fileTypeExtensions[$fileType];
        $sql .= ' AND LOWER(SUBSTRING_INDEX(d.original_filename, ".", -1)) IN (' . implode(',', array_fill(0, count($extensions), '?')) . ')';
        array_push($params, ...$extensions);
    } elseif (!isset($fileTypeOptions[$fileType])) {
        $fileType = 'all';
    }
    if ($search !== '') {
        $sql .= ' AND (d.display_name LIKE ? OR d.original_filename LIKE ? OR d.category LIKE ? OR d.notes LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $sql .= ' ORDER BY d.created_at DESC, d.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $documents = $stmt->fetchAll();

    if ($previewId > 0) {
        $previewStmt = db()->prepare('SELECT d.*, u.full_name AS uploader_name FROM documents d JOIN users u ON u.id=d.uploaded_by WHERE d.id=? AND d.project_id=? AND d.folder_id <=> ? LIMIT 1');
        $previewStmt->execute([$previewId, $projectId, $folderFilterValue]);
        $previewDocument = $previewStmt->fetch() ?: null;
        if (!$previewDocument) {
            http_response_code(404);
            exit('Document not found in this project folder.');
        }
    }
}

$viewParams = ['project_id' => $projectId, 'view' => $view, 'folder_id' => $folderId];
if ($search !== '') $viewParams['q'] = $search;
if ($fileType !== 'all') $viewParams['file_type'] = $fileType;
$gridViewUrl = 'documents.php?' . http_build_query(array_merge($viewParams, ['view' => 'grid']));
$listViewUrl = 'documents.php?' . http_build_query(array_merge($viewParams, ['view' => 'list']));
$previewCloseUrl = 'documents.php?' . http_build_query($viewParams);
$currentUrl = 'documents.php?' . http_build_query(['project_id' => $projectId, 'folder_id' => $folderId, 'view' => $view]);
$exportUrl = 'export.php?' . http_build_query(['module' => 'documents', 'project_id' => $projectId, 'folder_context' => 1, 'folder_id' => $folderId]);

$filteredProjects = array_values(array_filter($projects, static function (array $project) use ($projectSearch): bool {
    if ($projectSearch === '') return true;
    $haystack = strtolower((string)$project['project_code'] . ' ' . (string)$project['project_name']);
    return str_contains($haystack, strtolower($projectSearch));
}));

$uploadProjectId = $projectId > 0 ? $projectId : 0;
$closeUrl = $projectId > 0 ? $currentUrl : 'documents.php';
$renameFolder = ($modal === 'rename_folder' && $folderEditId > 0) ? ($folderMap[$folderEditId] ?? null) : null;
if ($modal === 'move_document' && $documentEditId > 0 && $selectedProject && $canManageFolders) {
    $moveStmt = db()->prepare('SELECT * FROM documents WHERE id=? AND project_id=? LIMIT 1');
    $moveStmt->execute([$documentEditId, $projectId]);
    $moveDocument = $moveStmt->fetch() ?: null;
}
if ($modal === 'move_document' && (!$moveDocument || !$canManageFolders)) {
    http_response_code(404);
    exit('Document not found or you do not have permission to move it.');
}
if ($modal === 'rename_folder' && (!$renameFolder || (int)$renameFolder['project_id'] !== $projectId || !$canManageFolders)) {
    http_response_code(404);
    exit('Folder not found or you do not have permission to rename it.');
}
if (!in_array($modal, ['upload', 'create_folder', 'rename_folder', 'move_document'], true)) $modal = '';
$pageTitle = 'Documents & Evidence';
$activePage = 'documents';
include __DIR__ . '/includes/layout_header.php';
?>
<?php if (!$selectedProject): ?>
    <?= page_heading('PROJECT DELIVERY', 'Documents & Evidence', '', ($projects ? '<a class="btn btn-primary" href="documents.php?modal=upload">' . icon('upload') . ' Upload</a>' : '') . '<a class="btn btn-secondary" href="export.php?module=documents">' . icon('download') . ' Export</a>') ?>
    <section class="document-library-summary">
        <div class="document-library-summary-item"><span>Projects</span><strong><?= count($projects) ?></strong></div>
        <div class="document-library-summary-item"><span>With files</span><strong><?= $foldersWithFiles ?></strong></div>
        <div class="document-library-summary-item"><span>Total files</span><strong><?= $totalFiles ?></strong></div>
    </section>
    <div class="document-folder-toolbar">
        <div><h2>Projects</h2></div>
        <form method="get" class="document-folder-search">
            <label class="filter-search"><?= icon('search') ?><input type="search" name="project_q" value="<?= h($projectSearch) ?>" placeholder="Search projects..."></label>
            <button class="btn btn-secondary btn-small" type="submit">Search</button>
        </form>
    </div>
    <div class="document-folder-grid">
        <?php if (!$filteredProjects): ?>
            <div class="panel empty-state" style="grid-column:1/-1"><?= icon('folder-search') ?><strong>No projects found</strong></div>
        <?php endif; ?>
        <?php foreach ($filteredProjects as $project): $pid = (int)$project['id']; $count = $folderStats[$pid] ?? 0; $latest = $folderLatest[$pid] ?? null; ?>
            <a class="document-folder-card" href="documents.php?project_id=<?= $pid ?>">
                <div class="document-folder-top"><span class="document-folder-icon"><?= icon('folder') ?></span><span class="document-folder-count"><?= $count ?> file<?= $count === 1 ? '' : 's' ?></span></div>
                <div class="document-folder-copy"><small><?= h($project['project_code']) ?></small><h3><?= h($project['project_name']) ?></h3></div>
                <div class="document-folder-bottom"><?php if ($latest): ?><span><?= h(date_display(substr($latest['created_at'], 0, 10), true)) ?></span><?php endif; ?><strong>Open <?= icon('arrow-up-right') ?></strong></div>
            </a>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <?php
    $headerActions = '<a class="btn btn-secondary" href="documents.php">' . icon('arrow-left') . ' Projects</a>';
    $headerActions .= '<a class="btn btn-secondary" href="' . h($currentUrl . '&modal=create_folder') . '">' . icon('folder-plus') . ' New folder</a>';
    $headerActions .= '<a class="btn btn-primary" href="' . h($currentUrl . '&modal=upload') . '">' . icon('upload') . ' Upload</a>';
    $headerActions .= '<a class="btn btn-secondary" href="' . h($exportUrl) . '">' . icon('download') . ' Export</a>';
    ?>
    <?= page_heading('PROJECT FILES', 'Documents', '', $headerActions) ?>
    <div class="document-project-context">
        <span class="document-project-folder-icon"><?= icon($currentFolder ? 'folder-open' : 'folder') ?></span>
        <div>
            <small><?= h($selectedProject['project_code']) ?></small>
            <strong><?= h($selectedProject['project_name']) ?></strong>
            <span><?php $projectFileCount = $folderId > 0 ? $folderContextCount : (int)($folderStats[$projectId] ?? 0); ?><?= $projectFileCount ?> file<?= $projectFileCount === 1 ? '' : 's' ?></span>
        </div>
        <a href="documents.php" class="document-back-link">Projects <?= icon('chevron-right') ?></a>
    </div>
    <nav class="document-breadcrumbs" aria-label="Folder path">
        <a href="documents.php?project_id=<?= $projectId ?>"><?= icon('home') ?> Root</a>
        <?php foreach ($breadcrumbFolders as $index => $crumb): ?>
            <span><?= icon('chevron-right') ?></span>
            <?php if ($index === count($breadcrumbFolders) - 1): ?><strong><?= h($crumb['folder_name']) ?></strong><?php else: ?><a href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= (int)$crumb['id'] ?>"><?= h($crumb['folder_name']) ?></a><?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <section class="document-subfolder-section">
        <div class="document-subfolder-heading"><h2>Folders</h2><span><?= count($childFolders) ?></span></div>
        <?php if ($childFolders): ?>
            <div class="document-subfolder-grid">
                <?php foreach ($childFolders as $child): $childId = (int)$child['id']; $childCount = $folderTotalDocCount[$childId] ?? 0; $childCountDirect = $folderDirectDocCount[$childId] ?? 0; ?>
                    <article class="document-subfolder-card">
                        <a class="document-subfolder-open" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $childId ?>">
                            <span class="document-folder-icon"><?= icon('folder') ?></span>
                            <span class="document-subfolder-copy"><strong><?= h($child['folder_name']) ?></strong><small><?= $childCount ?> file<?= $childCount === 1 ? '' : 's' ?> · <?= count($childrenByParent[$childId] ?? []) ?> folder<?= count($childrenByParent[$childId] ?? []) === 1 ? '' : 's' ?></small></span>
                            <?= icon('chevron-right') ?>
                        </a>
                        <?php if ($canManageFolders || $canDeleteFolders): ?>
                            <div class="document-subfolder-actions">
                                <?php if ($canManageFolders): ?>
                                    <a class="icon-btn" title="Rename folder" aria-label="Rename <?= h($child['folder_name']) ?>" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;modal=rename_folder&amp;folder_edit=<?= $childId ?>"><?= icon('pencil') ?></a>
                                <?php endif; ?>
                                <?php if ($canDeleteFolders): ?>
                                    <form method="post" action="actions.php" onsubmit="return confirm('Delete this empty folder?')">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_document_folder"><input type="hidden" name="folder_id" value="<?= $childId ?>"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>">
                                        <button class="icon-btn" type="submit" title="Delete empty subfolder" aria-label="Delete <?= h($child['folder_name']) ?>"><?= icon('trash-2') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="document-subfolder-empty"><span><?= icon('folder-plus') ?></span><div><strong>No folders yet</strong></div></div>
        <?php endif; ?>
    </section>

    <?php if ($latestDocument): $latestExt = strtoupper(pathinfo($latestDocument['original_filename'], PATHINFO_EXTENSION)); ?>
        <section class="document-latest-panel">
            <div class="document-latest-label"><span><?= icon('clock-3') ?> LATEST UPLOAD</span><small><?= h(date_display(substr($latestDocument['created_at'], 0, 10), true)) ?> · <?= h(date('H:i', strtotime($latestDocument['created_at']))) ?></small></div>
            <div class="document-latest-body">
                <span class="file-icon <?= $latestExt === 'PDF' ? 'pdf' : (in_array($latestExt, ['XLS','XLSX','CSV'], true) ? 'sheet' : (in_array($latestExt, ['DOC','DOCX'], true) ? 'doc' : '')) ?>"><?= icon($latestExt === 'PDF' ? 'file-pdf' : (in_array($latestExt, ['XLS','XLSX','CSV'], true) ? 'file-spreadsheet' : (in_array($latestExt, ['PNG','JPG','JPEG'], true) ? 'file-image' : 'file-text'))) ?></span>
                <div class="document-latest-copy"><strong><?= h($latestDocument['display_name']) ?></strong><span><?= h($latestExt) ?> · <?= h(format_file_size((int)$latestDocument['file_size'])) ?> · <?= h($latestDocument['category']) ?></span></div>
                <div class="document-latest-actions"><a class="btn btn-secondary btn-small" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;preview_id=<?= (int)$latestDocument['id'] ?>&amp;view=<?= h($view) ?>"><?= icon('eye') ?> Preview</a><a class="btn btn-primary btn-small" href="download.php?id=<?= (int)$latestDocument['id'] ?>"><?= icon('download') ?> Download</a></div>
            </div>
        </section>
    <?php else: ?>
        <div class="document-latest-empty"><span><?= icon('file-plus-2') ?></span><div><strong>No files yet</strong></div></div>
    <?php endif; ?>

    <section class="document-list-section">
        <div class="document-list-heading"><div><h2>Files</h2></div><div class="document-list-heading-actions"><span><?= count($documents) ?> files</span><div class="document-view-switch" role="group" aria-label="Document layout"><a class="<?= $view === 'grid' ? 'active' : '' ?>" href="<?= h($gridViewUrl) ?>" aria-label="Grid view" aria-pressed="<?= $view === 'grid' ? 'true' : 'false' ?>"><?= icon('layout-grid') ?><span>Grid</span></a><a class="<?= $view === 'list' ? 'active' : '' ?>" href="<?= h($listViewUrl) ?>" aria-label="List view" aria-pressed="<?= $view === 'list' ? 'true' : 'false' ?>"><?= icon('list') ?><span>List</span></a></div></div></div>
        <form method="get" class="document-filter-bar">
            <input type="hidden" name="project_id" value="<?= $projectId ?>"><input type="hidden" name="folder_id" value="<?= $folderId ?>"><input type="hidden" name="view" value="<?= h($view) ?>">
            <label class="filter-search"><?= icon('search') ?><input type="search" name="q" value="<?= h($search) ?>" placeholder="Search files..."></label>
            <select class="filter-select" name="file_type" aria-label="Filter by file type"><?php foreach ($fileTypeOptions as $value => $label): ?><option value="<?= h($value) ?>" <?= $fileType === $value ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select>
            <button class="btn btn-secondary btn-small" type="submit"><?= icon('filter') ?> Filter</button>
            <?php if ($search !== '' || $fileType !== 'all'): ?><a class="btn btn-quiet btn-small" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;view=<?= h($view) ?>">Clear</a><?php endif; ?>
        </form>
        <?php if ($view === 'grid'): ?>
            <div class="doc-grid document-project-doc-grid">
                <?php if (!$documents): ?><div class="panel empty-state" style="grid-column:1/-1"><?= icon('file-search') ?><strong>No matching files</strong></div><?php endif; ?>
                <?php foreach ($documents as $document): $ext = strtoupper(pathinfo($document['original_filename'], PATHINFO_EXTENSION)); $klass = $ext === 'PDF' ? 'pdf' : (in_array($ext, ['XLS','XLSX','CSV'], true) ? 'sheet' : (in_array($ext, ['DOC','DOCX'], true) ? 'doc' : '')); $ico = $ext === 'PDF' ? 'file-pdf' : (in_array($ext, ['XLS','XLSX','CSV'], true) ? 'file-spreadsheet' : (in_array($ext, ['PNG','JPG','JPEG'], true) ? 'file-image' : (in_array($ext, ['PPT','PPTX'], true) ? 'presentation' : 'file-text'))); ?>
                    <article class="doc-card document-file-card"><div class="file-icon <?= h($klass) ?>"><?= icon($ico) ?></div><div class="doc-info"><strong title="<?= h($document['display_name']) ?>"><?= h($document['display_name']) ?></strong><small><?= h($document['category']) ?> · <?= h($ext) ?> · <?= h(format_file_size((int)$document['file_size'])) ?></small><?php if (trim((string)$document['notes']) !== ''): ?><p class="document-file-notes" title="<?= h($document['notes']) ?>"><?= h($document['notes']) ?></p><?php endif; ?><div class="doc-meta"><span>By <?= h($document['uploader_name']) ?></span><span><?= h(date_display(substr($document['created_at'], 0, 10), true)) ?> · <?= h(date('H:i', strtotime($document['created_at']))) ?></span></div><div class="document-file-actions">
                        <a class="icon-btn" title="Preview" aria-label="Preview <?= h($document['display_name']) ?>" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;preview_id=<?= (int)$document['id'] ?>&amp;view=<?= h($view) ?>&amp;q=<?= rawurlencode($search) ?>&amp;file_type=<?= h($fileType) ?>"><?= icon('eye') ?></a>
                        <a class="icon-btn" title="Download" aria-label="Download <?= h($document['display_name']) ?>" href="download.php?id=<?= (int)$document['id'] ?>"><?= icon('download') ?></a>
                        <?php if ($canManageFolders): ?><a class="icon-btn" title="Move" aria-label="Move <?= h($document['display_name']) ?>" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;modal=move_document&amp;document_edit=<?= (int)$document['id'] ?>"><?= icon('folder-input') ?></a><?php endif; ?>
                        <?php if ($canManageFolders): ?><form method="post" action="actions.php" onsubmit="return confirm('Delete this document? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_document"><input type="hidden" name="document_id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>"><button class="icon-btn" type="submit" title="Delete" aria-label="Delete <?= h($document['display_name']) ?>"><?= icon('trash-2') ?></button></form><?php endif; ?>
                    </div></div></article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="document-file-list" role="table" aria-label="Project documents">
                <div class="document-file-list-head" role="row"><span>Document</span><span>Category</span><span>Size</span><span>Owner</span><span>Updated</span><span>Actions</span></div>
                <?php if (!$documents): ?><div class="panel empty-state"><strong>No matching files</strong></div><?php endif; ?>
                <?php foreach ($documents as $document): $ext = strtoupper(pathinfo($document['original_filename'], PATHINFO_EXTENSION)); $klass = $ext === 'PDF' ? 'pdf' : (in_array($ext, ['XLS','XLSX','CSV'], true) ? 'sheet' : (in_array($ext, ['DOC','DOCX'], true) ? 'doc' : '')); $ico = $ext === 'PDF' ? 'file-pdf' : (in_array($ext, ['XLS','XLSX','CSV'], true) ? 'file-spreadsheet' : (in_array($ext, ['PNG','JPG','JPEG'], true) ? 'file-image' : (in_array($ext, ['PPT','PPTX'], true) ? 'presentation' : 'file-text'))); ?>
                    <div class="document-file-list-row" role="row"><div class="document-list-name"><span class="file-icon <?= h($klass) ?>"><?= icon($ico) ?></span><span><strong><?= h($document['display_name']) ?></strong><small><?= h($document['original_filename']) ?> · <?= h($ext) ?></small></span></div><span class="document-list-category"><?= h($document['category']) ?></span><span class="document-list-size"><?= h(format_file_size((int)$document['file_size'])) ?></span><span class="document-list-uploader"><?= h($document['uploader_name']) ?></span><span class="document-list-date"><?= h(date_display(substr($document['created_at'], 0, 10), true)) ?> · <?= h(date('H:i', strtotime($document['created_at']))) ?></span><div class="document-list-actions"><a class="icon-btn" title="Preview document" aria-label="Preview <?= h($document['display_name']) ?>" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;preview_id=<?= (int)$document['id'] ?>&amp;view=<?= h($view) ?>&amp;q=<?= rawurlencode($search) ?>&amp;file_type=<?= h($fileType) ?>"><?= icon('eye') ?></a><a class="icon-btn" title="Download document" aria-label="Download <?= h($document['display_name']) ?>" href="download.php?id=<?= (int)$document['id'] ?>"><?= icon('download') ?></a><?php if ($canManageFolders): ?><a class="icon-btn" title="Move document" aria-label="Move <?= h($document['display_name']) ?>" href="documents.php?project_id=<?= $projectId ?>&amp;folder_id=<?= $folderId ?>&amp;modal=move_document&amp;document_edit=<?= (int)$document['id'] ?>"><?= icon('folder-input') ?></a><?php endif; ?><?php if ($canManageFolders): ?><form method="post" action="actions.php" onsubmit="return confirm('Delete this document? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_document"><input type="hidden" name="document_id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>"><button class="icon-btn" type="submit" title="Delete document" aria-label="Delete <?= h($document['display_name']) ?>"><?= icon('trash-2') ?></button></form><?php endif; ?></div></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($previewDocument): $previewExt = strtolower(pathinfo($previewDocument['original_filename'], PATHINFO_EXTENSION)); $browserPreviewable = in_array($previewExt, ['pdf','png','jpg','jpeg','txt','csv'], true); ?>
    <div class="overlay document-preview-overlay"><section class="modal document-preview-modal" role="dialog" aria-modal="true" aria-labelledby="documentPreviewTitle"><div class="modal-header"><div><div class="eyebrow">PREVIEW</div><h2 id="documentPreviewTitle"><?= h($previewDocument['display_name']) ?></h2><p><?= h($previewDocument['original_filename']) ?> · <?= h(strtoupper($previewExt)) ?> · <?= h(format_file_size((int)$previewDocument['file_size'])) ?></p></div><a class="icon-btn" href="<?= h($previewCloseUrl) ?>" aria-label="Close document preview"><?= icon('x') ?></a></div>
        <?php if ($browserPreviewable): ?><div class="document-preview-stage"><iframe src="preview.php?id=<?= (int)$previewDocument['id'] ?>" title="Preview of <?= h($previewDocument['display_name']) ?>" loading="eager"></iframe></div><?php else: ?><div class="document-preview-unavailable"><span><?= icon('file-text') ?></span><h3>Preview unavailable</h3><p>Download this file to view it.</p><a class="btn btn-primary" href="download.php?id=<?= (int)$previewDocument['id'] ?>"><?= icon('download') ?> Download document</a></div><?php endif; ?>
        <div class="modal-footer document-preview-footer"><span>Uploaded by <?= h($previewDocument['uploader_name']) ?> · <?= h(date_display(substr($previewDocument['created_at'], 0, 10), true)) ?></span><div><a class="btn btn-secondary" href="download.php?id=<?= (int)$previewDocument['id'] ?>"><?= icon('download') ?> Download</a><a class="btn btn-primary" href="<?= h($previewCloseUrl) ?>">Done</a></div></div>
    </section></div>
<?php endif; ?>

<?php if ($modal === 'upload'): ?>
    <div class="overlay"><section class="modal document-upload-modal" role="dialog" aria-modal="true" aria-labelledby="documentUploadTitle"><div class="modal-header"><div><div class="eyebrow">DOCUMENT REPOSITORY</div><h2 id="documentUploadTitle">Upload</h2></div><a class="icon-btn" href="<?= h($closeUrl) ?>" aria-label="Close upload window"><?= icon('x') ?></a></div>
        <form method="post" action="actions.php" enctype="multipart/form-data"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="upload_document"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>">
            <div class="field-group"><label>Project <em>*</em></label><select class="field-select" name="project_id" required><?php if ($uploadProjectId === 0): ?><option value="" selected disabled>Select project...</option><?php endif; ?><?php foreach ($projects as $project): ?><option value="<?= (int)$project['id'] ?>" <?= (int)$project['id'] === $uploadProjectId ? 'selected' : '' ?>><?= h($project['project_code'] . ' · ' . $project['project_name']) ?></option><?php endforeach; ?></select></div>
            <?php if ($selectedProject): ?><div class="field-group"><label>Folder</label><select class="field-select" name="folder_id"><option value="0" <?= $folderId === 0 ? 'selected' : '' ?>>Project root</option><?php foreach ($folderSelectOptions as $option): ?><option value="<?= (int)$option['id'] ?>" <?= (int)$option['id'] === $folderId ? 'selected' : '' ?>><?= h($option['label']) ?></option><?php endforeach; ?></select></div><?php else: ?><div class="field-hint">Choose the destination folder after selecting a project.</div><?php endif; ?>
            <div class="field-group"><label>Name <em>*</em></label><input class="field-input" name="display_name" required maxlength="255" placeholder="e.g. Project Status Report"></div>
            <div class="form-grid"><div class="field-group"><label>Category <em>*</em></label><select class="field-select" name="category" required><?php foreach (['Project document','Technical document','Evidence','Meeting record','Design','Report','Correspondence','Other'] as $category): ?><option><?= h($category) ?></option><?php endforeach; ?></select></div><div class="field-group"><label>File <em>*</em></label><input class="field-input document-file-input" type="file" name="document_file" required accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.png,.jpg,.jpeg"><span class="field-hint">PDF, Office, CSV, TXT, JPG or PNG.</span></div></div>
            <div class="field-group"><label>Notes <span class="field-label-optional">Optional</span></label><textarea class="field-textarea document-upload-notes" name="notes" maxlength="10000" placeholder="Add a short note..."></textarea><span class="field-hint">Shown in the project notification.</span></div>
            <div class="field-hint">Maximum file size: <?= (int)setting_value('max_upload_mb', (string)app_config('upload_max_mb')) ?> MB.</div>
        </div><div class="modal-footer"><a class="btn btn-quiet" href="<?= h($closeUrl) ?>">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('upload') ?> Upload</button></div></form>
    </section></div>
<?php elseif ($modal === 'create_folder' && $selectedProject): ?>
    <div class="overlay"><section class="modal document-upload-modal" role="dialog" aria-modal="true" aria-labelledby="createFolderTitle"><div class="modal-header"><div><div class="eyebrow">PROJECT DOCUMENT REPOSITORY</div><h2 id="createFolderTitle">New folder</h2><p>Inside: <?= h($currentFolder ? $currentFolder['folder_name'] : $selectedProject['project_name']) ?></p></div><a class="icon-btn" href="<?= h($closeUrl) ?>" aria-label="Close create folder window"><?= icon('x') ?></a></div>
        <form method="post" action="actions.php"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="create_document_folder"><input type="hidden" name="project_id" value="<?= $projectId ?>"><input type="hidden" name="parent_id" value="<?= $folderId ?>"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>"><div class="field-group"><label>Folder name <em>*</em></label><input class="field-input" name="folder_name" required maxlength="150" autofocus placeholder="e.g. File Tender"></div><div class="field-hint">Up to 8 folder levels.</div></div><div class="modal-footer"><a class="btn btn-quiet" href="<?= h($closeUrl) ?>">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('folder-plus') ?> Create</button></div></form>
    </section></div>
<?php elseif ($modal === 'rename_folder' && $renameFolder): ?>
    <div class="overlay"><section class="modal document-upload-modal" role="dialog" aria-modal="true" aria-labelledby="renameFolderTitle"><div class="modal-header"><div><div class="eyebrow">PROJECT DOCUMENT REPOSITORY</div><h2 id="renameFolderTitle">Rename folder</h2></div><a class="icon-btn" href="<?= h($closeUrl) ?>" aria-label="Close rename folder window"><?= icon('x') ?></a></div>
        <form method="post" action="actions.php"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="rename_document_folder"><input type="hidden" name="folder_id" value="<?= (int)$renameFolder['id'] ?>"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>"><div class="field-group"><label>Folder name <em>*</em></label><input class="field-input" name="folder_name" required maxlength="150" value="<?= h($renameFolder['folder_name']) ?>" autofocus></div></div><div class="modal-footer"><a class="btn btn-quiet" href="<?= h($closeUrl) ?>">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('save') ?> Save name</button></div></form>
    </section></div>
<?php elseif ($modal === 'move_document' && $moveDocument): ?>
    <div class="overlay"><section class="modal document-upload-modal" role="dialog" aria-modal="true" aria-labelledby="moveDocumentTitle"><div class="modal-header"><div><div class="eyebrow">PROJECT DOCUMENT REPOSITORY</div><h2 id="moveDocumentTitle">Move document</h2></div><a class="icon-btn" href="<?= h($closeUrl) ?>" aria-label="Close move document window"><?= icon('x') ?></a></div>
        <form method="post" action="actions.php"><div class="modal-body"><?= csrf_field() ?><input type="hidden" name="action" value="move_document_to_folder"><input type="hidden" name="document_id" value="<?= (int)$moveDocument['id'] ?>"><input type="hidden" name="return_to" value="<?= h($currentUrl) ?>"><div class="document-move-summary"><span class="file-icon"><?= icon('file-text') ?></span><div><strong><?= h($moveDocument['display_name']) ?></strong><small><?= h($moveDocument['original_filename']) ?></small></div></div><div class="field-group"><label>Destination folder <em>*</em></label><select class="field-select" name="destination_folder_id"><option value="0">Project root</option><?php foreach ($folderSelectOptions as $option): ?><option value="<?= (int)$option['id'] ?>" <?= (int)$option['id'] === (int)($moveDocument['folder_id']??0) ? 'selected' : '' ?>><?= h($option['label']) ?></option><?php endforeach; ?></select></div></div><div class="modal-footer"><a class="btn btn-quiet" href="<?= h($closeUrl) ?>">Cancel</a><button class="btn btn-primary" type="submit"><?= icon('folder-input') ?> Move document</button></div></form>
    </section></div>
<?php endif; ?>
<?php include __DIR__ . '/includes/layout_footer.php'; ?>
