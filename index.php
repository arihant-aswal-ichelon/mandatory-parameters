<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SEO Mandatory Parameter Checker</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary:      #2563eb;
            --primary-dark: #1e40af;
            --code-clr:     #0369a1;
            --code-bg:      #e0f2fe;
            --code-border:  #7dd3fc;
            --ai-clr:       #7c3aed;
            --ai-bg:        #ede9fe;
            --ai-border:    #c4b5fd;
            --manual-clr:   #0f766e;
            --manual-bg:    #ccfbf1;
            --manual-border:#5eead4;
            --success:      #16a34a;
            --danger:       #dc2626;
            --blog-h:       #6d28d9;
            --lp-h:         #0d9488;
            --surface:      #f8fafc;
            --card-shadow:  0 2px 12px rgba(0,0,0,.07);
        }

        * { box-sizing: border-box; }

        body {
            background: #f1f5f9;
            font-family: 'DM Sans', sans-serif;
            min-height: 100vh;
            font-size: 14px;
        }

        /* ── Top Bar ── */
        .top-bar {
            background: #000222;
            color: #fff;
            padding: 1.4rem 2rem;
            border-radius: 0 0 24px 24px;
            margin-bottom: 1.5rem;
            box-shadow: 0 4px 24px rgba(37,99,235,.22);
            position: relative;
            overflow: hidden;
        }
        .top-bar.blog-mode   { background: #000222; }
        .top-bar.lp-mode     { background: #000222; }

        .top-title { font-weight: 700; font-size: 1.25rem; letter-spacing: -.3px; }
        .top-sub   { font-size: .8rem; opacity: .75; margin-top: .15rem; }

        /* ── Sheet Tabs ── */
        .sheet-tabs {
            display: flex;
            gap: .4rem;
            background: rgba(255,255,255,.12);
            padding: .3rem;
            border-radius: 12px;
            backdrop-filter: blur(8px);
        }
        .sheet-tab {
            padding: .4rem 1.1rem;
            font-size: .78rem;
            font-weight: 600;
            border-radius: 8px;
            color: rgba(255,255,255,.7);
            cursor: pointer;
            border: none;
            background: transparent;
            transition: all .18s;
            display: flex;
            align-items: center;
            gap: .35rem;
            white-space: nowrap;
        }
        .sheet-tab.active  { background: rgba(255,255,255,.28); color: #fff; }
        .sheet-tab:hover:not(.active) { background: rgba(255,255,255,.14); color: #fff; }

        /* ── Main Card ── */
        .main-card {
            background: #fff;
            border-radius: 18px;
            box-shadow: var(--card-shadow);
            overflow: hidden;
        }

        /* ── Form ── */
        .form-section { padding: 1.5rem 1.75rem; }
        .form-label { font-weight: 600; color: #374151; font-size: .82rem; margin-bottom: .35rem; }
        .form-control, .input-group-text {
            border-radius: 10px !important;
            border-color: #d1d5db;
            font-size: .875rem;
        }
        .form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }

        .btn-run {
            background: #000222;
            color: #fff; border: none; border-radius: 10px;
            font-weight: 600; padding: .65rem 1.8rem; font-size: .875rem;
            transition: all .2s; display: inline-flex; align-items: center; gap: .5rem;
        }
        .btn-run:hover  { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(37,99,235,.35); color: #fff; }
        .btn-run:active { transform: translateY(0); }
        .btn-run.blog-mode { background: #000222; }
        .btn-run.lp-mode   { background: #000222; }

        .loading .spinner-wrap { display: inline-block !important; }
        .loading .btn-icon     { display: none !important; }

        /* ── Result Status Row ── */
        .result-toprow {
            background: #fff;
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            padding: .9rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .6rem;
            margin-bottom: .75rem;
        }
        .client-name { font-weight: 700; font-size: 1rem; color: #1e293b; }

        .sheet-pill {
            display: inline-flex; align-items: center; gap: .3rem;
            padding: .22rem .7rem; border-radius: 20px;
            font-size: .72rem; font-weight: 700;
        }
        .sheet-pill.website { background: #dbeafe; color: #1e40af; }
        .sheet-pill.blog    { background: #ede9fe; color: #5b21b6; }
        .sheet-pill.lp      { background: #ccfbf1; color: #0f766e; }

        .status-badge {
            display: inline-flex; align-items: center; gap: .3rem;
            padding: .3rem .8rem; border-radius: 50px;
            font-size: .75rem; font-weight: 600;
        }
        .badge-new    { background: #dbeafe; color: #1d4ed8; }
        .badge-exists { background: #dcfce7; color: #166534; }
        .badge-error  { background: #fee2e2; color: #991b1b; }

        /* ── Score Card ── */
        .score-card {
            background: #fff;
            border-radius: 14px;
            box-shadow: var(--card-shadow);
            padding: 1rem 1.25rem;
            margin-bottom: .75rem;
        }

        /* ── SECTION BLOCKS ── */
        .section-block {
            background: #fff;
            border-radius: 16px;
            box-shadow: var(--card-shadow);
            margin-bottom: .75rem;
            overflow: hidden;
        }

        .section-header {
            display: flex; align-items: center; justify-content: space-between;
            padding: .85rem 1.25rem;
            cursor: pointer;
            user-select: none;
            gap: .75rem;
        }
        .section-header:hover { filter: brightness(.97); }

        /* Code section */
        .section-block.code-section .section-header   { background: linear-gradient(135deg, #e0f2fe, #bae6fd); }
        .section-block.code-section .section-title    { color: var(--code-clr); }

        /* AI section */
        .section-block.ai-section .section-header     { background: linear-gradient(135deg, #ede9fe, #ddd6fe); }
        .section-block.ai-section .section-title      { color: var(--ai-clr); }

        /* Manual section */
        .section-block.manual-section .section-header { background: linear-gradient(135deg, #f0fdf4, #dcfce7); }
        .section-block.manual-section .section-title  { color: #15803d; }

        .section-title {
            font-weight: 700; font-size: .88rem;
            display: flex; align-items: center; gap: .5rem;
            flex-grow: 1;
        }
        .section-icon {
            width: 28px; height: 28px; border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: .85rem; flex-shrink: 0;
        }
        .code-section   .section-icon { background: var(--code-clr); color: #fff; }
        .ai-section     .section-icon { background: var(--ai-clr); color: #fff; }
        .manual-section .section-icon { background: #15803d; color: #fff; }

        .section-counter {
            font-size: .7rem; font-weight: 600; padding: .18rem .55rem;
            border-radius: 20px; white-space: nowrap;
        }
        .code-section   .section-counter { background: var(--code-clr); color: #fff; }
        .ai-section     .section-counter { background: var(--ai-clr); color: #fff; }
        .manual-section .section-counter { background: #15803d; color: #fff; }

        .section-chevron { font-size: .75rem; transition: transform .25s; color: #94a3b8; }
        .section-block.collapsed .section-chevron { transform: rotate(-90deg); }

        .section-body { padding: 1rem 1.25rem; }
        .section-block.collapsed .section-body { display: none; }

        /* ── AI Status Bar ── */
        .ai-status-bar {
            display: flex; align-items: center; gap: .5rem;
            font-size: .75rem; color: var(--ai-clr); font-weight: 600;
            padding: .5rem .75rem; background: rgba(124,58,237,.06);
            border-radius: 8px; margin-bottom: .75rem;
        }
        .ai-status-bar.done { color: #15803d; background: rgba(21,128,61,.06); }
        .ai-status-bar.error { color: var(--danger); background: rgba(220,38,38,.06); }

        /* ── Check Cards Grid ── */
        .check-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: .7rem;
        }

        .check-item {
            display: flex; align-items: flex-start; gap: .65rem;
            flex-wrap: wrap;
            border-radius: 12px; padding: .8rem .95rem;
            font-size: .82rem; color: #374151;
            transition: all .18s;
            border: 1.5px solid transparent;
        }
        /* Code section item */
        .code-section .check-item.passed  { background: #f0f9ff; border-color: #7dd3fc; }
        .code-section .check-item.failed  { background: #fff5f5; border-color: #fca5a5; }

        /* AI section item */
        .ai-section .check-item.passed    { background: #f5f3ff; border-color: #c4b5fd; }
        .ai-section .check-item.failed    { background: #fff5f5; border-color: #fca5a5; }
        .ai-section .check-item.pending   { background: #fafaf9; border-color: #e5e7eb; }

        /* Manual section item */
        .manual-section .check-item.passed  { background: #f0fdf4; border-color: #86efac; }
        .manual-section .check-item.pending { background: #fafafa; border-color: #e2e8f0; }
        .manual-section .check-item.failed  { background: #fafafa; border-color: #e2e8f0; }

        .check-item input[type="checkbox"] {
            width: 17px; height: 17px; margin-top: 1px;
            cursor: pointer; flex-shrink: 0;
            accent-color: var(--success);
        }
        .code-section   .check-item input[type="checkbox"] { accent-color: var(--code-clr); }
        .ai-section     .check-item input[type="checkbox"] { accent-color: var(--ai-clr); }
        .manual-section .check-item input[type="checkbox"] { accent-color: var(--manual-clr); }

        .chk-label {
            font-weight: 600; font-size: .81rem; color: #1e293b;
            display: flex; align-items: center; gap: .35rem; flex-wrap: wrap;
        }
        .col-badge {
            font-size: .65rem; font-weight: 600;
            background: #e0e7ff; color: #3730a3;
            padding: 0 5px; border-radius: 20px;
        }
        .ai-badge {
            font-size: .62rem; font-weight: 600;
            background: #ede9fe; color: #5b21b6;
            padding: 0 5px; border-radius: 20px;
            display: inline-flex; align-items: center; gap: .2rem;
        }
        .chk-detail {
            margin-top: .18rem; font-size: .72rem; color: #64748b;
            line-height: 1.45; overflow-wrap: anywhere;
        }

        /* ── Shared Changes Panel ── */
        .changes-panel {
            display: none;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 24px rgba(37,99,235,.13);
            border: 2px solid #bfdbfe;
            margin-bottom: .75rem;
            overflow: hidden;
            animation: cpSlideIn .22s ease;
        }
        .changes-panel.open { display: block; }
        @keyframes cpSlideIn {
            from { opacity: 0; transform: translateY(-8px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .changes-panel-header {
            background: linear-gradient(135deg, #dbeafe, #eff6ff);
            padding: .8rem 1.25rem;
            display: flex; align-items: center; justify-content: space-between;
            border-bottom: 1.5px solid #bfdbfe;
        }
        .changes-panel-title {
            font-weight: 700; font-size: .85rem; color: #1e40af;
            display: flex; align-items: center; gap: .5rem;
        }
        .pending-count {
            background: #2563eb; color: #fff;
            font-size: .65rem; font-weight: 700;
            padding: .12rem .5rem; border-radius: 20px;
        }
        .changes-panel-body { padding: 1rem 1.25rem; }

        .pending-tags {
            display: flex; flex-wrap: wrap; gap: .35rem;
            margin-bottom: .9rem; padding-bottom: .75rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .pending-tag {
            display: inline-flex; align-items: center; gap: .3rem;
            background: #eff6ff; border: 1.5px solid #bfdbfe;
            color: #1e40af; font-size: .72rem; font-weight: 600;
            padding: .22rem .65rem; border-radius: 20px;
        }
        .pending-tag.unchecking { background: #fff5f5; border-color: #fca5a5; color: #991b1b; }

        .cp-fields { display: flex; gap: .75rem; flex-wrap: wrap; }
        .cp-fields > div { flex: 1; min-width: 200px; }
        .cp-label {
            font-size: .72rem; font-weight: 700; color: #475569;
            margin-bottom: .3rem; display: flex; align-items: center; gap: .3rem;
        }
        .cp-textarea {
            width: 100%; border-radius: 10px; border: 1.5px solid #d1d5db;
            font-family: 'DM Mono', monospace; font-size: .76rem; line-height: 1.7;
            padding: .55rem .75rem; resize: vertical; min-height: 100px;
            color: #1e293b; background: #f8fafc; transition: border-color .15s;
            outline: none;
        }
        .cp-textarea:focus { border-color: #2563eb; background: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,.1); }
        .cp-input {
            width: 100%; border-radius: 10px; border: 1.5px solid #d1d5db;
            font-family: 'DM Sans', sans-serif; font-size: .82rem;
            padding: .52rem .75rem; color: #1e293b; background: #f8fafc;
            transition: border-color .15s; outline: none;
        }
        .cp-input:focus { border-color: #2563eb; background: #fff; box-shadow: 0 0 0 3px rgba(37,99,235,.1); }

        .cp-actions { display: flex; gap: .5rem; justify-content: flex-end; margin-top: .9rem; }
        .btn-cp-apply {
            background: linear-gradient(135deg, #15803d, #16a34a);
            color: #fff; border: none; border-radius: 10px;
            font-size: .82rem; font-weight: 700;
            padding: .58rem 1.4rem; cursor: pointer;
            display: inline-flex; align-items: center; gap: .4rem;
            transition: all .18s; box-shadow: 0 3px 10px rgba(22,163,74,.3);
        }
        .btn-cp-apply:hover { background: linear-gradient(135deg, #166534, #15803d); transform: translateY(-1px); }
        .btn-cp-apply:active { transform: translateY(0); }
        .btn-cp-apply.saving { opacity: .65; pointer-events: none; }
        .btn-cp-cancel {
            background: #f8fafc; color: #64748b; border: 1.5px solid #e2e8f0;
            border-radius: 10px; font-size: .82rem; font-weight: 600;
            padding: .58rem 1.1rem; cursor: pointer;
            display: inline-flex; align-items: center; gap: .4rem; transition: all .15s;
        }
        .btn-cp-cancel:hover { background: #f1f5f9; color: #374151; }

        /* highlight card while it has a pending change */
        .check-item.pending-change {
            outline: 2px dashed #60a5fa;
            outline-offset: 2px;
        }
        /* ── AI skeleton loader */
        .ai-skeleton {
            height: 62px; border-radius: 12px;
            background: linear-gradient(90deg, #f3f0ff 25%, #e9e3ff 50%, #f3f0ff 75%);
            background-size: 200% 100%;
            animation: shimmer 1.5s infinite;
        }
        @keyframes shimmer {
            0%   { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }

        /* ── Empty Section Message ── */
        .empty-section {
            color: #94a3b8; font-size: .78rem;
            padding: .5rem; text-align: center; font-style: italic;
        }

        /* ── Log Box ── */
        .log-box {
            background: #0f172a; color: #94a3b8;
            border-radius: 12px; font-family: 'DM Mono', monospace;
            font-size: .72rem; padding: .9rem 1.1rem;
            max-height: 160px; overflow-y: auto;
        }
        .log-box .log-ok   { color: #4ade80; }
        .log-box .log-warn { color: #facc15; }
        .log-box .log-err  { color: #f87171; }
        .log-box .log-ai   { color: #a78bfa; }

        /* ── Misc ── */
        #results { display: none; }

        .divider { border: none; border-top: 1.5px solid #f1f5f9; margin: .75rem 0; }

        .form-text { font-size: .72rem; }

        @media (max-width: 640px) {
            .top-bar { padding: 1rem; border-radius: 0 0 16px 16px; }
            .check-grid { grid-template-columns: 1fr; }
            .sheet-tabs { flex-wrap: wrap; }
        }
    </style>
</head>
<body>

<div class="container-fluid" style="max-width: 900px; padding: 0 1rem 3rem;">

    <!-- Top Bar -->
    <div class="top-bar" id="topBar">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-table fs-5"></i>
                    <div class="top-title" id="topTitle">Mandatory Parameter Checker</div>
                </div>
                <div class="top-sub" id="topSub">Check &amp; register client websites in Google Sheets</div>
            </div>
            <div class="sheet-tabs">
                <button type="button" class="sheet-tab active" id="tabWebsite" onclick="switchSheet('Website')">
                    <i class="bi bi-globe2"></i> Website
                </button>
                <button type="button" class="sheet-tab" id="tabBlog" onclick="switchSheet('Blog')">
                    <i class="bi bi-journal-richtext"></i> Blog
                </button>
                <button type="button" class="sheet-tab" id="tabLP" onclick="switchSheet('Landing Page')">
                    <i class="bi bi-file-earmark-medical"></i> Landing Page
                </button>
            </div>
        </div>
    </div>

    <!-- Input Card -->
    <div class="main-card mb-3">
        <div class="form-section">
            <form id="checkerForm">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label">
                            <i class="bi bi-person-fill text-primary me-1"></i>Client Name
                        </label>
                        <input type="text" class="form-control" id="clientName" name="client_name"
                               placeholder="e.g. Queens Gynaecology" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" id="urlLabel">
                            <i class="bi bi-link-45deg text-primary me-1"></i>
                            <span id="urlLabelText">Website URL</span>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-globe text-muted"></i></span>
                            <input type="url" class="form-control" id="clientUrl" name="client_url"
                                   placeholder="https://www.example.com/" required>
                        </div>
                        <div class="form-text text-muted" id="urlHelp">Include <code>https://</code> in the URL</div>
                    </div>
                </div>
                <div class="mt-3 d-flex gap-2 align-items-center flex-wrap">
                    <button type="submit" class="btn-run" id="submitBtn">
                        <span class="spinner-wrap" style="display:none;">
                            <span class="spinner-border spinner-border-sm"></span>
                        </span>
                        <i class="bi bi-search btn-icon"></i>
                        <span class="btn-text">Check &amp; Register</span>
                    </button>
                    <button type="reset" class="btn btn-sm btn-outline-secondary rounded-3" onclick="resetResults()">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
                    </button>
                    <span id="activeSheetLabel" class="sheet-pill website ms-auto">
                        <i class="bi bi-globe2"></i> Website Sheet
                    </span>
                </div>
            </form>
        </div>
    </div>

    <!-- Results -->
    <div id="results">

        <!-- Status Row -->
        <div class="result-toprow">
            <div class="client-name"><i class="bi bi-clipboard-data text-primary me-2"></i><span id="resultClient"></span></div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span id="resultSheetBadge" class="sheet-pill website"><i class="bi bi-globe2"></i> Website</span>
                <span id="statusBadge" class="status-badge"></span>
            </div>
        </div>

        <!-- Score -->
        <div id="scoreBar" class="score-card" style="display:none;">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0 d-flex align-items-center gap-2" style="font-size:.88rem;">
                    <i class="bi bi-bar-chart-fill text-primary"></i>Overall Score
                </h6>
                <span id="scoreText" class="fw-bold text-primary" style="font-size:.88rem;"></span>
            </div>
            <div class="progress" style="height:8px;border-radius:8px;">
                <div id="scoreProgress" class="progress-bar" role="progressbar"
                     style="width:0%;border-radius:8px;transition:width .6s ease;"></div>
            </div>
        </div>

        <!-- ── Section: Automatically Checked from Code ── -->
        <div class="section-block code-section" id="sectionCode">
            <div class="section-header" onclick="toggleSection('sectionCode')">
                <span class="section-title">Automatically Checked from Code</span>
                <span class="section-counter" id="codeCounter">0 / 0</span>
                <i class="bi bi-chevron-down section-chevron"></i>
            </div>
            <div class="section-body">
                <div class="check-grid" id="codeGrid"></div>
                <div class="empty-section" id="codeEmpty" style="display:none;">No code-based checks for this sheet.</div>
            </div>
        </div>

        <!-- ── Section: Automatically Checked from AI ── -->
        <div class="section-block ai-section" id="sectionAI">
            <div class="section-header" onclick="toggleSection('sectionAI')">
                <span class="section-title">Automatically Checked from AI</span>
                <span class="section-counter" id="aiCounter">0 / 0</span>
                <i class="bi bi-chevron-down section-chevron"></i>
            </div>
            <div class="section-body">
                <div class="ai-status-bar" id="aiStatusBar">
                    <span class="spinner-border spinner-border-sm" style="width:13px;height:13px;"></span>
                    Running AI checks via OpenAI…
                </div>
                <div class="check-grid" id="aiGrid"></div>
                <div class="empty-section" id="aiEmpty" style="display:none;">No AI-based checks for this sheet.</div>
            </div>
        </div>

        <!-- ── Section: Manually Checked ── -->
        <div class="section-block manual-section" id="sectionManual">
            <div class="section-header" onclick="toggleSection('sectionManual')">
                <span class="section-title">Manually Checked</span>
                <span class="section-counter" id="manualCounter">0 / 0</span>
                <i class="bi bi-chevron-down section-chevron"></i>
            </div>
            <div class="section-body">
                <p class="text-muted mb-2" style="font-size:.75rem;">
                    <i class="bi bi-info-circle me-1"></i>Tick each item after verifying manually. Changes sync to Google Sheets instantly.
                </p>
                <div class="check-grid" id="manualGrid"></div>
                <div class="empty-section" id="manualEmpty" style="display:none;">No manual checks for this sheet.</div>
            </div>
        </div>


        <!-- ── Shared Changes Panel ── -->
        <div class="changes-panel" id="changesPanel">
            <div class="changes-panel-header">
                <div class="changes-panel-title">
                    <i class="bi bi-pencil-square"></i>
                    Pending Changes
                    <span class="pending-count" id="pendingCount">0</span>
                </div>
                <span style="font-size:.72rem;color:#3b82f6;font-weight:500;">
                    Fill in the reason for each change, then click Apply changes.
                </span>
            </div>
            <div class="changes-panel-body">
                <!-- Tags showing which checkboxes are being changed -->
                <div class="pending-tags" id="pendingTags"></div>

                <div class="cp-fields">
                    <div>
                        <div class="cp-label">
                            <i class="bi bi-chat-left-text"></i> Reason
                            <span style="font-weight:400;color:#94a3b8;">(Comments in Sheet Col W)</span>
                        </div>
                        <textarea class="cp-textarea" id="cpReason" placeholder="Parameter Name: your reason here&#10;Parameter Name: your reason here"></textarea>
                    </div>
                    <div style="max-width:260px;min-width:200px;">
                        <div class="cp-label">
                            <i class="bi bi-person-check"></i> Approval from
                            <span style="font-weight:400;color:#94a3b8;">(Sheet Col Y)</span>
                        </div>
                        <input type="text" class="cp-input" id="cpApproval" placeholder="Name of approver">
                    </div>
                </div>

                <div class="cp-actions">
                    <button class="btn-cp-cancel" onclick="cancelAllChanges()">
                        <i class="bi bi-x-lg"></i> Cancel
                    </button>
                    <button class="btn-cp-apply" id="btnApplyChanges" onclick="applyAllChanges()">
                        <i class="bi bi-check2-all"></i> Apply changes
                    </button>
                </div>
            </div>
        </div>

        <!-- Log -->
        <div class="main-card p-3 mt-1">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="bi bi-terminal text-secondary"></i>
                <span class="fw-bold" style="font-size:.82rem;">Process Log</span>
            </div>
            <div class="log-box" id="logBox"></div>
        </div>

    </div><!-- /results -->
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>

const SECTION_MAP = {
    'Website': {
        code: ['url_no_www', 'fav_icon', 'images', 'social_media', 'cta', 'ga_gtm_og'],
        ai:   ['footer_quicklinks', 'testimonials', 'blog_section'],
    },
    'Blog': {
        code: [],
        ai:   ['blog_pagination'],
    },
    'Landing Page': {
        code: ['gtm', 'calls_whatsapp'],
        ai:   ['faqs', 'testimonials'],
    },
};

function getSection(sheet, key) {
    const map = SECTION_MAP[sheet] || { code: [], ai: [] };
    if (map.code.includes(key)) return 'code';
    if (map.ai.includes(key))   return 'ai';
    return 'manual';
}

/* ============================================================
   Sheet Config
   ============================================================ */
const SHEET_CFG = {
    'Website': {
        tabId:    'tabWebsite',
        icon:     'bi-globe2',
        label:    'Website Sheet',
        pilClass: 'website',
        heroMode: '',
        btnMode:  '',
        title:    'Mandatory Parameter Checker',
        subtitle: 'Check & register client websites in Google Sheets',
        urlHint:  'Include <code>https://</code> in the URL',
        urlLabel: 'Website URL',
        endpoint: 'process.php',
    },
    'Blog': {
        tabId:    'tabBlog',
        icon:     'bi-journal-richtext',
        label:    'Blog Sheet',
        pilClass: 'blog',
        heroMode: 'blog-mode',
        btnMode:  'blog-mode',
        title:    'Blog Parameter Checker',
        subtitle: 'Check & register client blog pages in Google Sheets',
        urlHint:  'Enter the blog listing URL, e.g. <code>https://www.example.com/blog/</code>',
        urlLabel: 'Blog Listing URL',
        endpoint: 'process_blog.php',
    },
    'Landing Page': {
        tabId:    'tabLP',
        icon:     'bi-file-earmark-medical',
        label:    'Landing Page Sheet',
        pilClass: 'lp',
        heroMode: 'lp-mode',
        btnMode:  'lp-mode',
        title:    'Landing Page Checker',
        subtitle: 'Check & register landing pages in Google Sheets',
        urlHint:  'Enter the landing page URL, e.g. <code>https://www.example.com/lp/service/</code>',
        urlLabel: 'Landing Page URL',
        endpoint: 'process_lp.php',
    },
};

/* ============================================================
   State
   ============================================================ */
let currentRowIndex = null;
let currentData     = null;
let currentSheet    = 'Website';
let url = '', name = '';

/* ============================================================
   Sheet Switcher
   ============================================================ */
function switchSheet(sheet) {
    currentSheet = sheet;
    const cfg = SHEET_CFG[sheet];

    ['Website','Blog','Landing Page'].forEach(s => {
        document.getElementById(SHEET_CFG[s].tabId).classList.toggle('active', s === sheet);
    });

    const bar = document.getElementById('topBar');
    bar.classList.remove('blog-mode','lp-mode');
    if (cfg.heroMode) bar.classList.add(cfg.heroMode);

    const btn = document.getElementById('submitBtn');
    btn.classList.remove('blog-mode','lp-mode');
    if (cfg.btnMode) btn.classList.add(cfg.btnMode);

    document.getElementById('topSub').textContent     = cfg.subtitle;
    document.getElementById('urlHelp').innerHTML      = cfg.urlHint;
    document.getElementById('urlLabelText').textContent = cfg.urlLabel;

    const pill = document.getElementById('activeSheetLabel');
    pill.className = 'sheet-pill ms-auto ' + cfg.pilClass;
    pill.innerHTML = `<i class="bi ${cfg.icon}"></i> ${cfg.label}`;

    resetResults();
}

/* ============================================================
   Section Toggle (collapse/expand)
   ============================================================ */
function toggleSection(id) {
    document.getElementById(id).classList.toggle('collapsed');
}

/* ============================================================
   Form Submit
   ============================================================ */
document.getElementById('checkerForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('submitBtn');
    name = document.getElementById('clientName').value.trim();
    url  = document.getElementById('clientUrl').value.trim();

    btn.classList.add('loading');
    document.getElementById('results').style.display = 'none';

    const endpoint = SHEET_CFG[currentSheet].endpoint;

    try {
        const fd = new FormData();
        fd.append('client_name', name);
        fd.append('client_url',  url);

        const res  = await fetch(endpoint, { method: 'POST', body: fd });
        const data = await res.json();

        currentRowIndex = data.row_index;
        currentData     = data;
        renderResults(data, name);
    } catch (err) {
        alert('Error contacting server: ' + err.message);
    } finally {
        btn.classList.remove('loading');
    }
});

let pendingChanges = {};

function getPendingKeys() { return Object.keys(pendingChanges); }

/* ============================================================
   Checkbox interaction — queue change, update shared panel
   ============================================================ */
function onCheckboxChange(key, newChecked, col, cbEl) {
    if (!currentRowIndex) {
        cbEl.checked = !newChecked; // revert — no row loaded
        return;
    }

    const label    = currentData?.checked_cols?.[key]?.label || key;
    const prevSaved = cbEl.getAttribute('data-prev') === '1';

    if (newChecked === prevSaved) {
        // Toggled back to original saved state → remove from pending
        removePending(key);
    } else {
        // New change → add/update pending
        pendingChanges[key] = { col, label, newChecked, prevChecked: prevSaved };
        markCardPending(key, true);
        addLineToCpReason(label);
        refreshChangesPanel();
    }
}

/* Add "Label: " line to textarea (only if not already there) */
function addLineToCpReason(label) {
    const ta  = document.getElementById('cpReason');
    const line = label + ': ';
    if (!ta.value.includes(label + ':')) {
        ta.value = ta.value ? ta.value.trimEnd() + '\n' + line : line;
    }
}

/* Remove a label line from the textarea */
function removeLineFromCpReason(label) {
    const ta = document.getElementById('cpReason');
    const lines = ta.value.split('\n');
    ta.value = lines.filter(l => !l.startsWith(label + ':')).join('\n').trim();
    if (ta.value) ta.value += '\n'; // keep trailing newline tidy
}

function removePending(key) {
    const p = pendingChanges[key];
    if (!p) return;
    removeLineFromCpReason(p.label);
    delete pendingChanges[key];
    markCardPending(key, false);
    // Restore card visual to saved state
    const cbEl = document.querySelector(`input[data-key="${key}"]`);
    if (cbEl) cbEl.checked = p.prevChecked;
    const item = document.querySelector(`.check-item[data-key="${key}"]`);
    if (item) {
        item.className = item.className.replace(/\b(passed|failed|pending)\b/g, '').trim();
        item.classList.add(p.prevChecked ? 'passed' : 'failed');
    }
    refreshChangesPanel();
}

function markCardPending(key, on) {
    const item = document.querySelector(`.check-item[data-key="${key}"]`);
    if (!item) return;
    item.classList.toggle('pending-change', on);
    if (on) {
        const p = pendingChanges[key];
        item.className = item.className.replace(/\b(passed|failed|pending)\b/g, '').trim();
        item.classList.add(p?.newChecked ? 'passed' : 'failed');
    }
}

function refreshChangesPanel() {
    const keys  = getPendingKeys();
    const panel = document.getElementById('changesPanel');

    if (keys.length === 0) {
        panel.classList.remove('open');
        return;
    }

    panel.classList.add('open');
    document.getElementById('pendingCount').textContent = keys.length;

    // Rebuild tags
    const tagsEl = document.getElementById('pendingTags');
    tagsEl.innerHTML = keys.map(k => {
        const p = pendingChanges[k];
        const cls = p.newChecked ? '' : 'unchecking';
        const icon = p.newChecked ? 'bi-check-circle-fill' : 'bi-x-circle-fill';
        return `<span class="pending-tag ${cls}">
            <i class="bi ${icon}"></i>${escHtml(p.label)}
        </span>`;
    }).join('');

    // Scroll panel into view
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

/* ============================================================
   Apply All Changes
   ============================================================ */
async function applyAllChanges() {
    const keys = getPendingKeys();
    if (keys.length === 0) return;

    const reasonText = document.getElementById('cpReason').value.trim();
    const approval   = document.getElementById('cpApproval').value.trim();
    const btn        = document.getElementById('btnApplyChanges');

    btn.classList.add('saving');
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving\u2026';

    let allOk = true;

    // Step 1: Update each checkbox value only — no comments yet
    for (const key of keys) {
        const p = pendingChanges[key];
        try {
            const fd = new FormData();
            fd.append('row_index',  currentRowIndex);
            fd.append('column',     p.col);
            fd.append('value',      p.newChecked ? '1' : '0');
            fd.append('client_url', url);
            fd.append('sheet_name', currentSheet);

            const res  = await fetch('update_checkbox.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.success) throw new Error(data.error || 'Unknown');

            const cbEl = document.querySelector(`input[data-key="${key}"]`);
            if (cbEl) cbEl.setAttribute('data-prev', p.newChecked ? '1' : '0');

            const item = document.querySelector(`.check-item[data-key="${key}"]`);
            if (item) {
                item.classList.remove('pending-change');
                item.className = item.className.replace(/\b(passed|failed|pending)\b/g, '').trim();
                item.classList.add(p.newChecked ? 'passed' : 'failed');
            }

            appendLog('ok', `[OK] "${p.label}" \u2192 ${p.newChecked ? '\u2713' : '\u2717'}`);

        } catch (err) {
            allOk = false;
            appendLog('err', `[ERR] Failed to save "${p.label}": ${err.message}`);
            const cbEl = document.querySelector(`input[data-key="${key}"]`);
            if (cbEl) cbEl.checked = p.prevChecked;
        }
    }

    // Step 2: Write comment block + approval ONCE — not per checkbox
    if (reasonText || approval) {
        try {
            const fd = new FormData();
            fd.append('row_index',     currentRowIndex);
            fd.append('sheet_name',    currentSheet);
            fd.append('comment_block', reasonText);
            fd.append('approval',      approval);
            fd.append('write_meta_only', '1'); // flag: skip checkbox update

            const res  = await fetch('update_checkbox.php', { method: 'POST', body: fd });
            const data = await res.json();

            if (data.success) {
                appendLog('ok',
                    '[OK] Comments saved to Col W' +
                    (approval ? ` | Approved by: ${approval} \u2192 Col Y` : '')
                );
            } else {
                appendLog('warn', '[WARN] Comments not saved: ' + (data.error || ''));
            }
        } catch (err) {
            appendLog('warn', '[WARN] Comment write error: ' + err.message);
        }
    }

    // Clear pending state
    pendingChanges = {};

    // Close + reset panel
    const panel = document.getElementById('changesPanel');
    panel.classList.remove('open');
    document.getElementById('cpReason').value   = '';
    document.getElementById('cpApproval').value = '';
    document.getElementById('pendingTags').innerHTML = '';

    btn.classList.remove('saving');
    btn.innerHTML = '<i class="bi bi-check2-all"></i> Apply changes';

    updateScore();

    if (allOk) {
        appendLog('ok', `[OK] All ${keys.length} change(s) saved to Google Sheets.`);
    }
}

/* ============================================================
   Cancel All Changes
   ============================================================ */
function cancelAllChanges() {
    const keys = [...getPendingKeys()]; // copy before we mutate
    keys.forEach(key => {
        const p = pendingChanges[key];
        // Revert checkbox
        const cbEl = document.querySelector(`input[data-key="${key}"]`);
        if (cbEl) cbEl.checked = p.prevChecked;
        // Revert card visual
        const item = document.querySelector(`.check-item[data-key="${key}"]`);
        if (item) {
            item.classList.remove('pending-change');
            item.className = item.className.replace(/\b(passed|failed|pending)\b/g, '').trim();
            item.classList.add(p.prevChecked ? 'passed' : 'failed');
        }
    });
    pendingChanges = {};

    // Hide + reset panel
    const panel = document.getElementById('changesPanel');
    panel.classList.remove('open');
    document.getElementById('cpReason').value   = '';
    document.getElementById('cpApproval').value = '';

    appendLog('warn', '[WARN] All pending changes cancelled — nothing saved.');
}

function updateScore() {
    const checkboxes = document.querySelectorAll('.check-item input[type="checkbox"]');
    let pass = 0, total = 0;
    checkboxes.forEach(cb => { total++; if (cb.checked) pass++; });
    const pct = total ? Math.round(pass / total * 100) : 0;
    document.getElementById('scoreText').textContent = `${pass}/${total} checks passed (${pct}%)`;
    const bar = document.getElementById('scoreProgress');
    bar.style.width = pct + '%';
    bar.className   = 'progress-bar ' + (pct >= 80 ? 'bg-success' : pct >= 50 ? 'bg-warning' : 'bg-danger');
}

/* ============================================================
   Build one check card
   ============================================================ */
/* ============================================================
   Build one check card (no inline panel — uses shared panel)
   ============================================================ */
function buildCard(key, c, section) {
    const passed = !!c.pass;
    const isAI   = section === 'ai';

    let stateClass = 'failed';
    if (passed)   stateClass = 'passed';
    else if (section === 'manual' || (isAI && c.pending)) stateClass = 'pending';


    const div = document.createElement('div');
    div.className = `check-item ${stateClass}`;
    div.setAttribute('data-key', key);

    div.innerHTML = `
        <input type="checkbox" ${passed ? 'checked' : ''} data-key="${key}" data-col="${escHtml(c.col)}"
               data-prev="${passed ? '1' : '0'}"
               onchange="onCheckboxChange('${key}', this.checked, '${escHtml(c.col)}', this)">
        <div style="flex:1;min-width:0;">
            <div class="chk-label">
                ${escHtml(c.label)}
                <span class="col-badge">Col ${escHtml(c.col)}</span>
            </div>
            <div class="chk-detail">${escHtml(c.detail || (isAI && !c.detail ? 'Running AI check…' : ''))}</div>
        </div>`;
    return div;
}

function renderResults(data, clientDisplayName) {
    document.getElementById('results').style.display = 'block';
    document.getElementById('resultClient').textContent = clientDisplayName;

    const cfg = SHEET_CFG[currentSheet];

    // Sheet badge
    const rsBadge = document.getElementById('resultSheetBadge');
    rsBadge.className = 'sheet-pill ' + cfg.pilClass;
    rsBadge.innerHTML = `<i class="bi ${cfg.icon}"></i> ${cfg.label}`;

    // Status badge
    const badge = document.getElementById('statusBadge');
    if (data.success) {
        badge.className = data.is_new ? 'status-badge badge-new' : 'status-badge badge-exists';
        badge.innerHTML = data.is_new
            ? '<i class="bi bi-plus-circle-fill"></i> New Row Added'
            : '<i class="bi bi-check-circle-fill"></i> Already Exists — Re-checked';
    } else {
        badge.className = 'status-badge badge-error';
        badge.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> Error';
    }

    const cols = data.checked_cols || {};
    const keys = Object.keys(cols);

    // Score (initial — AI pending doesn't count yet)
    document.getElementById('scoreBar').style.display = 'block';
    updateScoreFromCols(cols, keys);

    // Clear grids
    ['codeGrid','aiGrid','manualGrid'].forEach(id => document.getElementById(id).innerHTML = '');

    const secKeys = { code: [], ai: [], manual: [] };
    const secPass = { code: 0, ai: 0, manual: 0 };

    keys.forEach(key => {
        const c = cols[key];
        const sec = getSection(currentSheet, key);
        secKeys[sec].push(key);
        if (c.pass) secPass[sec]++;

        if (sec === 'ai') {
            // Show skeleton first, real card after AI call
            const skel = document.createElement('div');
            skel.className = 'ai-skeleton';
            skel.id = `ai-skel-${key}`;
            document.getElementById('aiGrid').appendChild(skel);
        } else {
            const card = buildCard(key, c, sec);
            document.getElementById(sec + 'Grid').appendChild(card);
        }
    });

    // Empty messages
    ['code','ai','manual'].forEach(sec => {
        const el = document.getElementById(sec + 'Empty');
        el.style.display = secKeys[sec].length === 0 ? 'block' : 'none';
    });

    // Counters
    document.getElementById('codeCounter').textContent   = `${secPass.code}/${secKeys.code.length}`;
    document.getElementById('aiCounter').textContent     = `…/${secKeys.ai.length}`;
    document.getElementById('manualCounter').textContent = `${secPass.manual}/${secKeys.manual.length}`;

    // Log
    const log = document.getElementById('logBox');
    log.innerHTML = (data.logs || []).map(l => {
        const cls = l.startsWith('[OK]')   ? 'log-ok'
                  : l.startsWith('[WARN]') ? 'log-warn'
                  : l.startsWith('[ERR]')  ? 'log-err' : '';
        return `<div class="${cls}">${escHtml(l)}</div>`;
    }).join('');

    document.getElementById('results').scrollIntoView({ behavior: 'smooth', block: 'start' });

    // Run AI checks
    if (secKeys.ai.length > 0) {
        runAIChecks(url, cols, secKeys.ai, secPass);
    } else {
        document.getElementById('aiStatusBar').style.display = 'none';
    }
}

/* ============================================================
   Run AI Checks
   ============================================================ */
async function runAIChecks(pageUrl, cols, aiKeys, secPass) {
    const statusBar = document.getElementById('aiStatusBar');
    statusBar.className = 'ai-status-bar';
    statusBar.innerHTML = '<span class="spinner-border spinner-border-sm" style="width:13px;height:13px;"></span> Running AI checks via OpenAI…';

    appendLog('ai', '[AI] Starting OpenAI-powered checks…');

    try {
        const fd = new FormData();
        fd.append('url',        pageUrl);
        fd.append('sheet_name', currentSheet);

        const res  = await fetch('ai_check.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (!data.success) throw new Error(data.error || 'AI check failed');

        const results = data.results || {};
        let aiPassCount = 0;

        aiKeys.forEach(key => {
            const skel = document.getElementById(`ai-skel-${key}`);
            const col  = cols[key];

            // Merge AI result into col data
            if (results[key]) {
                col.pass   = results[key].pass;
                col.detail = results[key].detail || col.detail;
            }
            if (col.pass) aiPassCount++;

            // Replace skeleton with real card
            const card = buildCard(key, col, 'ai');
            if (skel) skel.replaceWith(card);
            else document.getElementById('aiGrid').appendChild(card);

            appendLog('ai', `[AI] ${col.label}: ${col.pass ? '✓ Pass' : '✗ Fail'} — ${col.detail}`);
        });

        // Update AI counter
        document.getElementById('aiCounter').textContent = `${aiPassCount}/${aiKeys.length}`;

        // Update AI results in Google Sheets
        if (currentRowIndex) {
            for (const key of aiKeys) {
                if (!results[key]) continue;
                const col = cols[key];
                const fd2 = new FormData();
                fd2.append('row_index',  currentRowIndex);
                fd2.append('column',     col.col);
                fd2.append('value',      col.pass ? '1' : '0');
                fd2.append('client_url', url);
                fd2.append('sheet_name', currentSheet);
                fetch('update_checkbox.php', { method: 'POST', body: fd2 });
            }
        }

        statusBar.className = 'ai-status-bar done';
        statusBar.innerHTML = '<i class="bi bi-check-circle-fill"></i> AI checks complete.';

        updateScore();

    } catch (err) {
        // On error, replace skeletons with failed cards
        aiKeys.forEach(key => {
            const skel = document.getElementById(`ai-skel-${key}`);
            const col  = cols[key] || {};
            col.detail = col.detail || 'AI check unavailable — verify manually.';
            const card = buildCard(key, col, 'ai');
            if (skel) skel.replaceWith(card);
        });

        const count = aiKeys.filter(k => cols[k]?.pass).length;
        document.getElementById('aiCounter').textContent = `${count}/${aiKeys.length}`;

        statusBar.className = 'ai-status-bar error';
        statusBar.innerHTML = `<i class="bi bi-exclamation-triangle-fill"></i> AI check error: ${escHtml(err.message)}`;
        appendLog('warn', '[WARN] AI checks failed: ' + err.message);
        updateScore();
    }
}

/* ============================================================
   Score helper
   ============================================================ */
function updateScoreFromCols(cols, keys) {
    const pass  = keys.filter(k => cols[k]?.pass).length;
    const total = keys.length;
    const pct   = total ? Math.round(pass / total * 100) : 0;
    document.getElementById('scoreText').textContent = `${pass}/${total} checks passed (${pct}%)`;
    const bar = document.getElementById('scoreProgress');
    bar.style.width = pct + '%';
    bar.className   = 'progress-bar ' + (pct >= 80 ? 'bg-success' : pct >= 50 ? 'bg-warning' : 'bg-danger');
}

/* ============================================================
   Helpers
   ============================================================ */
function appendLog(type, text) {
    const lb  = document.getElementById('logBox');
    const div = document.createElement('div');
    div.className   = type === 'ok' ? 'log-ok' : type === 'ai' ? 'log-ai' : type === 'warn' ? 'log-warn' : 'log-err';
    div.textContent = text;
    lb.appendChild(div);
    lb.scrollTop = lb.scrollHeight;
}

function escHtml(s) {
    return String(s || '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function resetResults() {
    pendingChanges = {};
    const cp = document.getElementById('changesPanel'); if (cp) cp.classList.remove('open');
    const cr = document.getElementById('cpReason'); if (cr) cr.value = '';
    const ca = document.getElementById('cpApproval'); if (ca) ca.value = '';
    const pt = document.getElementById('pendingTags'); if (pt) pt.innerHTML = '';
    // original lines below
    document.getElementById('results').style.display = 'none';
    currentRowIndex = null;
    currentData     = null;
}
</script>
</body>
</html>