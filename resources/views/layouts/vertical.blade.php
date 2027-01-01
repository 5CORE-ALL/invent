<!DOCTYPE html>
<html lang="en" data-sidenav-size="{{ $sidenav ?? 'default' }}" data-layout-mode="{{ $layoutMode ?? 'fluid' }}"
    data-layout-position="{{ $position ?? 'fixed' }}" data-menu-color="{{ $menuColor ?? 'dark' }}"
    data-topbar-color="{{ $topbarColor ?? 'light' }}">

<head>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    @unless($skipHighcharts ?? false)
    <script src="https://cdn.jsdelivr.net/npm/highcharts@11/highcharts.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/highcharts@11/modules/exporting.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/highcharts@11/modules/export-data.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/highcharts@11/modules/accessibility.js"></script>
    @endunless
    @include('layouts.shared/title-meta', [
        'title' => $title,
        'favicon' => $favicon ?? null,
        'faviconType' => $faviconType ?? null,
    ])
    @yield('css')
    @include('layouts.shared/head-css', ['mode' => $mode ?? '', 'demo' => $demo ?? ''])
    <style>
        /* Compact summary pills on every marketplace page that uses #summary-stats. */
        #summary-stats {
            padding: 0 !important;
            background: transparent !important;
            margin-top: .35rem !important;
        }
        #summary-stats > h6 { display: none; }
        #summary-stats .badge {
            font-size: 12px !important;
            padding: .25rem .4rem !important;
            white-space: nowrap;
        }
        #summary-stats .d-flex {
            flex-wrap: wrap !important;
            gap: .35rem !important;
        }
    </style>
    @stack('analytics-card-styles')
    
    <!-- PWA Meta Tags (single Invent PWA — reused by /chat) -->
    <link rel="manifest" href="{{ $manifestUrl ?? '/manifest.json' }}">
    <meta name="theme-color" content="{{ in_array(($title ?? ''), ['5Core Chat', 'Chat', 'Invent Chat'], true) ? '#3f0e40' : '#667eea' }}">
    <link rel="apple-touch-icon" href="{{ $appleTouchIcon ?? '/images/pwa-icon-192.png' }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ $appTitle ?? '5Core Chat' }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="application-name" content="{{ $appTitle ?? '5Core Chat' }}">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
</head>

<body class="{{ ($hideInventSidebar ?? false) ? 'invent-chat-page' : '' }}">
    <!-- Mobile Splash Screen -->
    @include('layouts.mobile-splash')
    
    <!-- Begin page -->
    <div class="wrapper">

        <!-- Desktop Navigation -->
        @include('layouts.shared/topbar')
        @unless($hideInventSidebar ?? false)
        @include('layouts.shared/left-sidebar')
        @endunless

        <!-- Mobile Header -->
        @unless($hideInventSidebar ?? false)
        @include('layouts.mobile-header')
        @endunless

        <div class="content-page">
            <div class="content">

                <!-- Start Content-->
                <div class="container-fluid">
                    @yield('content')
                </div>
                <!-- container -->

            </div>
            <!-- content -->

            @include('layouts.shared/footer')
        </div>

    </div>
    <!-- END wrapper -->

    @unless($hideFloatingTaskButton ?? false)
    {{-- The Add Task button now lives in the topbar (see
         resources/views/layouts/shared/topbar.blade.php), placed after the
         world clocks. The task form sidebar below is still opened by it via
         the shared #open-task-form-btn id. --}}

    <!-- Floating Task Form Sidebar -->
    <div id="floating-task-form" style="position: fixed; 
                                         top: 0; 
                                         right: -420px; 
                                         width: 30%; 
                                         min-width: 280px;
                                         height: 100vh;
                                         max-height: 100vh;
                                         background: white; 
                                         box-shadow: -5px 0 25px rgba(0,0,0,0.3); 
                                         z-index: 1050; 
                                         overflow-y: auto; 
                                         transition: right 0.3s ease;
                                         padding: 0;
                                         display: none;">
        
        <!-- Header: compact actions + close -->
        <div class="position-relative d-flex align-items-center flex-wrap gap-2"
             style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 12px 63px 12px 18px;">
            <button type="submit"
                    form="quick-task-form"
                    id="quick-task-header-submit"
                    class="btn btn-success btn-sm px-2 py-1 shadow-sm quick-task-header-primary-btn"
                    title="Create Task"
                    aria-label="Create Task">
                <i class="mdi mdi-plus-circle"></i>
            </button>
            <button type="button"
                    id="quick-task-save-create-more-btn"
                    class="btn btn-warning btn-sm px-2 py-1 text-dark shadow-sm border border-dark border-opacity-10"
                    title="Save this task and clear the form for another">
                Save &amp; More
            </button>
            <button type="button"
                    id="quick-task-create-channel-btn"
                    class="btn btn-light btn-sm px-2 py-1 text-dark shadow-sm"
                    title="Create this task once for every active channel. Group becomes the channel name.">
                <i class="mdi mdi-plus me-1"></i>Channel Task
            </button>
            <button type="button"
                    id="close-task-form-btn"
                    class="btn-close btn-close-white position-absolute"
                    style="top: 50%;
                           right: 15px;
                           transform: translateY(-50%);"
                    aria-label="Close">
            </button>
        </div>
        
        <!-- Form body with padding -->
        <div style="padding: 12px;">
        <div id="quick-task-success-alert" class="alert alert-success py-1 px-2 mb-2 d-none" style="font-size: 15px; line-height: 1.35;" role="status" aria-live="polite"></div>

        <form id="quick-task-form" action="{{ route('tasks.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            
            <div style="margin-bottom: 9px;">
                <label for="quick_group" class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Group</label>
                <input type="text" class="form-control" id="quick_group" name="group" placeholder="Group" style="font-size: 15px; padding: 5px 9px; height: 39px;">
            </div>
            
            <div style="margin-bottom: 9px;">
                <div class="d-flex align-items-center justify-content-between" style="margin-bottom: 2px;">
                    <label for="quick_title" class="form-label mb-0" style="font-size: 13.5px; font-weight: 600;">Task <span class="text-danger">*</span></label>
                    <button type="button" id="quick-add-task-btn" class="btn btn-link btn-sm p-0" style="font-size: 13px; font-weight: 600; text-decoration: none;">
                        <i class="mdi mdi-plus"></i> Add task
                    </button>
                </div>
                <div id="quick-task-title-list">
                    <div class="quick-task-title-row d-flex align-items-center gap-1">
                        <input type="text" class="form-control quick-task-title-input" id="quick_title" name="titles[]" placeholder="Enter Task" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                    </div>
                </div>
            </div>

            <div style="margin-bottom: 9px;">
                <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">
                    <i class="mdi mdi-monitor-screenshot me-1"></i>Screenshots
                </label>
                <div id="quick_screenshot_list" class="d-flex flex-wrap gap-2 mb-1"></div>
                <div id="quick_screenshot_paste" class="quick-ss-paste" tabindex="0" contenteditable="true" spellcheck="false">
                    Click here, then <strong>Ctrl+V</strong> / <strong>Cmd+V</strong> to paste a snippet.
                </div>
                {{-- Picker only: files are mirrored into the hidden screenshots[] input below. --}}
                <input type="file" class="form-control mt-1" id="quick_screenshot_picker" accept="image/*" multiple style="font-size: 13.5px; padding: 3px 6px; height: 39px;">
                <input type="file" id="quick_screenshots_input" name="screenshots[]" accept="image/*" multiple class="d-none" tabindex="-1" aria-hidden="true">
                <div class="text-muted" style="font-size: 11px; margin-top: 2px;">Win+Shift+S or Cmd+Shift+4, then paste. Or choose files. Max 12.</div>
            </div>
            
            @php
                $quickTaskUsers = \App\Models\User::where('is_active', true)->select('id', 'name')->orderBy('name')->get();
                $quickTaskIsAdmin = \App\Support\SuperAdminAccess::isTaskAdmin(Auth::user());
            @endphp
            <script type="application/json" id="quick-assignee-users-data">{!! json_encode($quickTaskUsers->map(fn ($u) => ['id' => (int) $u->id, 'name' => $u->name])->values()) !!}</script>
            <div style="margin-bottom: 9px;">
                <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Assignee(s) <span class="text-danger">*</span></label>
                <div class="quick-assignee-ms position-relative" id="quick_assignee_ms">
                    <button type="button" class="quick-assignee-ms-trigger" id="quick_assignee_ms_trigger" aria-haspopup="listbox" aria-expanded="false" aria-required="true">
                        <span class="quick-assignee-ms-label text-truncate">Select assignees</span>
                        <i class="mdi mdi-menu-down quick-assignee-ms-chevron"></i>
                    </button>
                    <div class="quick-assignee-ms-panel" id="quick_assignee_ms_panel" role="listbox" aria-multiselectable="true">
                        <input type="text" class="form-control form-control-sm quick-assignee-ms-search" id="quick_assignee_ms_search" placeholder="Search…" autocomplete="off" aria-label="Search assignees">
                        <button type="button" class="quick-assignee-ms-item quick-assignee-ms-select-all" id="quick_assignee_ms_select_all" role="checkbox" aria-checked="false">
                            <span class="quick-assignee-ms-box" aria-hidden="true">✓</span>
                            <span>Select all</span>
                        </button>
                        <ul class="quick-assignee-ms-list list-unstyled mb-0" id="quick_assignee_ms_list"></ul>
                    </div>
                    <div id="quick_assignee_hidden_wrap" class="quick-assignee-hidden-wrap"></div>
                </div>
                <div id="quick-task-mode-wrap" class="quick-task-mode-wrap d-none" role="group" aria-label="Joint or split task">
                    <div class="quick-task-mode-q">More than one assignee. Is this task joint or split? <span class="text-danger">*</span></div>
                    <div class="d-flex gap-2">
                        <label class="quick-task-mode-opt">
                            <input type="radio" name="quick_task_mode" value="joint">
                            <span class="quick-task-mode-opt-title">Joint</span>
                            <span class="quick-task-mode-opt-hint">One shared task</span>
                        </label>
                        <label class="quick-task-mode-opt">
                            <input type="radio" name="quick_task_mode" value="split">
                            <span class="quick-task-mode-opt-title">Split</span>
                            <span class="quick-task-mode-opt-hint">Each person gets a copy</span>
                        </label>
                    </div>
                    <input type="hidden" name="split_tasks" id="quick_split_tasks" value="1" disabled>
                </div>
            </div>

            <div style="margin-bottom: 9px;">
                <label for="quick_assignor_id" class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Assignor <span class="text-danger">*</span></label>
                @if($quickTaskIsAdmin)
                    <select class="form-select" id="quick_assignor_id" name="assignor_id" required style="font-size: 15px; padding: 5px 9px; height: 39px;">
                        <option value="">Select assignor</option>
                        @foreach($quickTaskUsers as $user)
                            <option value="{{ $user->id }}" {{ (int) Auth::id() === (int) $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="text" class="form-control" value="{{ Auth::user()->name }}" readonly style="font-size: 15px; padding: 5px 9px; height: 39px;">
                    <input type="hidden" id="quick_assignor_id" name="assignor_id" value="{{ Auth::id() }}">
                @endif
            </div>
            
            <div style="margin-bottom: 9px;">
                <label for="quick_etc_minutes" class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">ETC <span class="text-danger">*</span></label>
                <input type="number" class="form-control" id="quick_etc_minutes" name="etc_minutes" placeholder="10" value="10" style="font-size: 15px; padding: 5px 9px; height: 39px;">
            </div>

            <div style="margin-bottom: 9px;">
                <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Corrective Action</label>
                <label for="quick_is_corrective_action" class="d-flex align-items-center gap-2 mb-0 border rounded px-2" style="height: 39px; cursor: pointer;">
                    <input type="checkbox" class="form-check-input m-0" id="quick_is_corrective_action" name="is_corrective_action" value="1" style="width: 18px; height: 18px;">
                    <img src="{{ asset('assets/images/task-ca-icon.png') }}" alt="Corrective Action" style="width: 28px; height: 28px; object-fit: contain;">
                    <span style="font-size: 14px;">CA</span>
                </label>
            </div>

            <div style="margin-bottom: 9px;">
                <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Frequency <span style="font-weight: 400; color: #6c757d;">(pick one or more)</span></label>
                <div class="quick-task-freq d-flex gap-1 flex-wrap" role="group" aria-label="Task frequency">
                    <label class="quick-task-freq-opt">
                        <input type="checkbox" name="task_frequency[]" value="one_time" checked>
                        <span>One Time</span>
                    </label>
                    <label class="quick-task-freq-opt">
                        <input type="checkbox" name="task_frequency[]" value="daily">
                        <span>Daily</span>
                    </label>
                    <label class="quick-task-freq-opt">
                        <input type="checkbox" name="task_frequency[]" value="weekly">
                        <span>Weekly</span>
                    </label>
                    <label class="quick-task-freq-opt">
                        <input type="checkbox" name="task_frequency[]" value="monthly">
                        <span>Monthly</span>
                    </label>
                </div>
                <small class="text-muted quick-task-freq-hint d-none" style="font-size: 12px; display: block; margin-top: 3px;">Recurring tasks are scheduled and generated automatically.</small>
            </div>

            <!-- Hidden Fields with Defaults -->
            <input type="hidden" name="priority" value="normal">
            <input type="hidden" name="tid" value="{{ now()->format('Y-m-d\TH:i') }}">
            <input type="hidden" name="chat_message_id" id="quick_chat_message_id" value="">
            <input type="hidden" name="reference_link" id="quick_reference_link" value="">

            <!-- More Fields Toggle -->
            <button type="button" class="btn btn-outline-secondary w-100" id="toggle-quick-more-fields" style="font-size: 12px; padding: 3px 6px; height: 33px; margin-bottom: 9px;">
                <i class="mdi mdi-chevron-down" id="quick-toggle-icon" style="font-size: 13.5px;"></i> More
            </button>

            <!-- Additional Fields -->
            <div id="quick-additional-fields" style="display: none;">
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Priority</label>
                    <select class="form-select" name="priority_override" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                        <option value="normal" selected>Normal</option>
                        <option value="high">High</option>
                        <option value="low">Low</option>
                    </select>
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">TID</label>
                    <input type="datetime-local" class="form-control" name="tid_override" value="{{ now()->format('Y-m-d\TH:i') }}" style="font-size: 13.5px; padding: 3px 6px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">L1</label>
                    <input type="text" class="form-control" name="l1" placeholder="L1" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">L2</label>
                    <input type="text" class="form-control" name="l2" placeholder="L2" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Training</label>
                    <input type="text" class="form-control" name="training_link" placeholder="Training" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Video</label>
                    <input type="text" class="form-control" name="video_link" placeholder="Video" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Form</label>
                    <input type="text" class="form-control" name="form_link" placeholder="Form" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Report</label>
                    <input type="text" class="form-control" name="form_report_link" placeholder="Report" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">Checklist</label>
                    <input type="text" class="form-control" name="checklist_link" placeholder="Checklist" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
                <div style="margin-bottom: 9px;">
                    <label class="form-label" style="font-size: 13.5px; font-weight: 600; margin-bottom: 2px; display: block;">PL</label>
                    <input type="text" class="form-control" name="pl" placeholder="PL" style="font-size: 15px; padding: 5px 9px; height: 39px;">
                </div>
            </div>
        </form>
        </div>
    </div>

    <!-- Backdrop Overlay -->
    <div id="task-form-backdrop" style="position: fixed; 
                                         top: 0; 
                                         left: 0; 
                                         width: 100%; 
                                         height: 100%; 
                                         background: rgba(0,0,0,0.5); 
                                         z-index: 1040; 
                                         display: none;"></div>

    <style>
        .quick-task-header-primary-btn {
            font-size: 16.5px;
            font-weight: 600;
        }
        .quick-task-header-primary-btn .mdi {
            font-size: 1.2em;
            line-height: 1;
        }
        #quick-task-save-create-more-btn,
        #quick-task-create-channel-btn {
            font-size: 16.5px;
            font-weight: 600;
        }
        .quick-ss-paste {
            border: 2px dashed #adb5bd;
            border-radius: 6px;
            background: #f8f9fa;
            color: #6c757d;
            font-size: 13px;
            padding: 8px;
            text-align: center;
            cursor: text;
            outline: none;
        }
        .quick-ss-paste:focus {
            border-color: #667eea;
            background: #eef0ff;
        }
        .quick-ss-thumb {
            position: relative;
            width: 64px;
            height: 64px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            overflow: hidden;
            background: #fff;
        }
        .quick-ss-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .quick-ss-remove {
            position: absolute;
            top: 0;
            right: 0;
            width: 20px;
            height: 20px;
            padding: 0;
            border: 0;
            background: rgba(220, 53, 69, 0.9);
            color: #fff;
            font-size: 14px;
            line-height: 20px;
            cursor: pointer;
        }
        .quick-task-title-row + .quick-task-title-row {
            margin-top: 6px;
        }
        .quick-task-title-remove {
            width: 39px;
            height: 39px;
            flex-shrink: 0;
            font-size: 22px;
            line-height: 1;
            padding: 0;
        }

        .floating-task-btn {
            display: flex !important;
            z-index: 1035 !important;
        }

        body.task-form-open .floating-task-btn {
            opacity: 0 !important;
            pointer-events: none !important;
            transform: scale(0.9);
            transition: opacity 0.2s ease, transform 0.2s ease;
        }

        .floating-task-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(220, 53, 69, 0.6);
        }
        
        #floating-task-form::-webkit-scrollbar {
            width: 6px;
        }
        
        #floating-task-form::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        
        #floating-task-form::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 3px;
        }

        .quick-assignee-hidden-wrap {
            display: contents;
        }

        .quick-assignee-ms-trigger {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 9px;
            width: 100%;
            height: 39px;
            padding: 5px 12px 5px 9px;
            font-size: 15px;
            line-height: 1.2;
            text-align: left;
            color: #212529;
            background-color: #fff;
            border: 1px solid #ced4da;
            border-radius: 0.25rem;
            cursor: pointer;
        }
        .quick-assignee-ms-trigger:hover {
            border-color: #adb5bd;
        }
        .quick-assignee-ms-trigger:focus {
            border-color: #86b7fe;
            outline: 0;
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.15);
        }
        .quick-assignee-ms-trigger.is-invalid {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.15);
        }
        .quick-assignee-ms-trigger.is-open .quick-assignee-ms-chevron {
            transform: rotate(180deg);
        }
        .quick-assignee-ms-label {
            flex: 1;
            min-width: 0;
        }
        .quick-assignee-ms-label.has-value {
            color: #212529;
        }
        .quick-assignee-ms-chevron {
            flex-shrink: 0;
            font-size: 24px;
            line-height: 1;
            opacity: 0.65;
            transition: transform 0.15s ease;
        }
        .quick-assignee-ms-panel {
            position: fixed;
            z-index: 1080;
            max-height: 330px;
            display: none;
            flex-direction: column;
            background: #fff;
            border: 1px solid #ced4da;
            border-radius: 0.25rem;
            box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.12);
            overflow: hidden;
        }
        .quick-assignee-ms-panel.is-open {
            display: flex;
        }
        .quick-assignee-ms-search {
            font-size: 15px !important;
            padding: 6px 12px !important;
            border-radius: 0 !important;
            border-left: none !important;
            border-right: none !important;
            border-top: none !important;
        }
        .quick-assignee-ms-list {
            overflow-y: auto;
            max-height: 264px;
            padding: 6px 0;
        }
        .quick-assignee-ms-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 15px;
            font-size: 15px;
            line-height: 1.3;
            cursor: pointer;
            user-select: none;
        }
        .quick-assignee-ms-item:hover,
        .quick-assignee-ms-item:focus {
            background: #f8f9fa;
            outline: none;
        }
        .quick-assignee-ms-item.is-selected {
            background: #e7f1ff;
        }
        .quick-assignee-ms-item.is-hidden {
            display: none;
        }
        .quick-assignee-ms-box {
            width: 21px;
            height: 21px;
            border: 1px solid #adb5bd;
            border-radius: 3px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            line-height: 1;
            color: transparent;
        }
        .quick-assignee-ms-item.is-selected .quick-assignee-ms-box,
        .quick-assignee-ms-select-all.is-partial .quick-assignee-ms-box {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }
        .quick-assignee-ms-select-all {
            width: 100%;
            border: 0;
            border-bottom: 1px solid #e9ecef;
            background: #fff;
            font-weight: 600;
            text-align: left;
            color: #212529;
        }
        .quick-assignee-ms-select-all.is-disabled {
            opacity: 0.45;
            pointer-events: none;
        }
        .quick-task-mode-wrap {
            margin-top: 8px;
            padding: 8px;
            border: 1px solid #d6d9f5;
            border-radius: 0.25rem;
            background: #f7f8ff;
        }
        .quick-task-mode-wrap.is-invalid {
            border-color: #dc3545;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.15);
        }
        .quick-task-mode-q {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
            line-height: 1.35;
        }
        .quick-task-mode-opt {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 1px;
            margin: 0;
            padding: 6px 8px;
            border: 1px solid #ced4da;
            border-radius: 0.25rem;
            background: #fff;
            cursor: pointer;
            font-size: 13px;
            line-height: 1.2;
        }
        .quick-task-mode-opt:has(input:checked) {
            border-color: #667eea;
            background: #eef0ff;
            box-shadow: inset 0 0 0 1px #667eea;
        }
        .quick-task-mode-opt input {
            margin: 0 0 2px;
        }
        .quick-task-mode-opt-title {
            font-weight: 700;
        }
        .quick-task-mode-opt-hint {
            font-size: 11px;
            font-weight: 500;
            color: #6c757d;
        }
        .quick-task-freq-opt {
            flex: 1 1 auto;
            min-width: 70px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            margin: 0;
            padding: 7px 8px;
            border: 1px solid #ced4da;
            border-radius: 0.25rem;
            background: #fff;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.1;
            text-align: center;
        }
        .quick-task-freq-opt:has(input:checked) {
            border-color: #667eea;
            background: #eef0ff;
            box-shadow: inset 0 0 0 1px #667eea;
        }
        .quick-task-freq-opt input {
            margin: 0;
        }
        
        @media (max-width: 991.98px) {
            .floating-task-btn {
                top: auto !important;
                bottom: 84px !important;
                right: 12px !important;
                width: 50px !important;
                height: 50px !important;
                display: flex !important;
            }
            #floating-task-form {
                width: 100%;
                min-width: 0;
                max-width: 100%;
                right: -100%;
                height: 100vh;
                max-height: 100vh;
            }

            #quick-task-form .form-label {
                font-size: 18px !important;
                margin-bottom: 6px !important;
            }

            #quick-task-form .form-control,
            #quick-task-form .form-select {
                font-size: 21px !important;
                padding: 12px 15px !important;
                height: 60px !important;
            }
            .quick-task-title-remove {
                width: 60px;
                height: 60px !important;
                font-size: 28px;
            }
            #quick-add-task-btn {
                font-size: 18px !important;
            }

            .quick-assignee-ms-trigger {
                height: 60px !important;
                font-size: 21px !important;
                padding: 12px 15px !important;
            }
            .quick-assignee-ms-search {
                font-size: 21px !important;
                padding: 12px 15px !important;
            }
            .quick-assignee-ms-item {
                font-size: 21px !important;
                padding: 12px 18px !important;
            }
            .quick-task-mode-q,
            .quick-task-mode-opt {
                font-size: 16px !important;
            }
            .quick-task-mode-opt-hint {
                font-size: 13px !important;
            }
            .quick-task-freq-opt {
                font-size: 16px !important;
                padding: 11px 10px !important;
            }
            .quick-assignee-ms-panel {
                max-height: 420px;
            }
            .quick-assignee-ms-list {
                max-height: 330px;
            }

            #quick-task-form input[type="file"] {
                height: auto !important;
                min-height: 60px;
            }

            #toggle-quick-more-fields {
                font-size: 18px !important;
                height: 54px !important;
                padding: 9px 15px !important;
            }

            .quick-task-header-primary-btn,
            #quick-task-save-create-more-btn,
            #quick-task-create-channel-btn {
                font-size: 19.5px;
                padding: 9px 15px;
            }
        }

        @media all and (display-mode: standalone) and (max-width: 991.98px) {
            .floating-task-btn {
                bottom: calc(84px + env(safe-area-inset-bottom)) !important;
            }
        }
    </style>

    <script>
        $(document).ready(function() {
            let hideTaskFormTimer = null;

            function getTaskFormClosedOffset() {
                return window.matchMedia('(max-width: 991.98px)').matches ? '-100%' : '-420px';
            }

            function ensureTaskFormClosed() {
                clearTimeout(hideTaskFormTimer);
                $('#floating-task-form')
                    .css('right', getTaskFormClosedOffset())
                    .hide();
                $('#task-form-backdrop').hide();
                $('body').removeClass('task-form-open').css('overflow', 'auto');
            }

            function showQuickTaskForm() {
                clearTimeout(hideTaskFormTimer);
                $('#quick-task-success-alert').addClass('d-none').empty();
                clearTimeout(window.__quickTaskAlertTimer);
                $('#floating-task-form').show();
                requestAnimationFrame(function () {
                    $('#floating-task-form').css('right', '0');
                });
                $('#task-form-backdrop').fadeIn(300);
                $('body').addClass('task-form-open');
                $('body').css('overflow', 'hidden');
                $('#floating-task-form').scrollTop(0);
            }

            // Open floating task form
            $('#open-task-form-btn').on('click', function() {
                showQuickTaskForm();
            });

            window.openQuickTaskForm = function (opts) {
                opts = opts || {};
                var form = document.getElementById('quick-task-form');
                if (form) form.reset();
                if (typeof window.resetQuickTaskTitles === 'function') {
                    window.resetQuickTaskTitles();
                }
                if (typeof window.resetQuickTaskFrequency === 'function') {
                    window.resetQuickTaskFrequency();
                }
                if (typeof window.resetQuickTaskAssignees === 'function') {
                    window.resetQuickTaskAssignees();
                }
                $('#quick_etc_minutes').val('10');
                $('input[name="priority"]').val('normal');
                $('select[name="priority_override"]').val('normal');
                $('#quick-additional-fields').hide();
                $('#toggle-quick-more-fields').html('<i class="mdi mdi-chevron-down" id="quick-toggle-icon"></i> More');
                var assignorId = opts.assignorId || $('#quick_assignor_id').val();
                if (assignorId) {
                    $('#quick_assignor_id').val(String(assignorId));
                }
                if (opts.title) $('#quick_title').val(opts.title);
                if (opts.group) $('#quick_group').val(opts.group);
                $('#quick_chat_message_id').val(opts.chatMessageId || '');
                $('#quick_reference_link').val(opts.referenceLink || '');
                if (opts.assigneeIds && typeof window.setQuickTaskAssignees === 'function') {
                    window.setQuickTaskAssignees(opts.assigneeIds);
                }
                showQuickTaskForm();
                $('#quick_group').trigger('focus');
            };

            function closeQuickAssigneePanel() {
                var $panel = $('#quick_assignee_ms_panel');
                if (!$panel.length || !$panel.hasClass('is-open')) return;
                $panel.removeClass('is-open');
                $('#quick_assignee_ms_trigger').removeClass('is-open').attr('aria-expanded', 'false');
                $('#quick_assignee_ms_search').val('');
                $('#quick_assignee_ms_list .quick-assignee-ms-item').removeClass('is-hidden');
            }

            function positionQuickAssigneePanel() {
                var $btn = $('#quick_assignee_ms_trigger');
                var $panel = $('#quick_assignee_ms_panel');
                if (!$btn.length || !$panel.length || !$panel.hasClass('is-open')) return;
                var r = $btn[0].getBoundingClientRect();
                var spaceBelow = window.innerHeight - r.bottom - 8;
                var maxH = Math.min(330, Math.max(180, spaceBelow));
                $panel.css({
                    top: (r.bottom + 3) + 'px',
                    left: r.left + 'px',
                    width: r.width + 'px',
                    maxHeight: maxH + 'px'
                });
                $panel.find('.quick-assignee-ms-list').css('max-height', Math.max(120, maxH - 108) + 'px');
            }

            function openQuickAssigneePanel() {
                var $panel = $('#quick_assignee_ms_panel');
                if (!$panel.length) return;
                $panel.addClass('is-open');
                $('#quick_assignee_ms_trigger').addClass('is-open').attr('aria-expanded', 'true');
                positionQuickAssigneePanel();
                setTimeout(function () {
                    $('#quick_assignee_ms_search').trigger('focus');
                }, 0);
            }

            (function initQuickAssigneeMultiselect() {
                var $dataEl = $('#quick-assignee-users-data');
                var $list = $('#quick_assignee_ms_list');
                var $wrap = $('#quick_assignee_hidden_wrap');
                if (!$dataEl.length || !$list.length) return;

                var users = [];
                try {
                    users = JSON.parse($dataEl.text());
                } catch (e) {
                    return;
                }
                if (!Array.isArray(users)) return;

                var selected = new Map();

                users.forEach(function (u) {
                    var id = u.id;
                    var $li = $('<li/>', {
                        'class': 'quick-assignee-ms-item',
                        'role': 'option',
                        'tabindex': -1,
                        'data-id': id,
                        'aria-selected': 'false'
                    });
                    $li.append(
                        $('<span/>', { 'class': 'quick-assignee-ms-box', 'aria-hidden': 'true' }).text('✓'),
                        $('<span/>').text(u.name)
                    );
                    $list.append($li);
                });

                function syncHidden() {
                    $wrap.empty();
                    selected.forEach(function (_name, id) {
                        $wrap.append($('<input/>', { type: 'hidden', name: 'assignee_ids[]', value: id }));
                    });
                }

                function visibleItems() {
                    return $list.find('.quick-assignee-ms-item').not('.is-hidden');
                }

                function syncSelectAll() {
                    var $all = $('#quick_assignee_ms_select_all');
                    var $vis = visibleItems();
                    var total = $vis.length;
                    var picked = $vis.filter('.is-selected').length;
                    var $box = $all.find('.quick-assignee-ms-box');
                    $all.toggleClass('is-disabled', total === 0);
                    $all.removeClass('is-selected is-partial');
                    if (total > 0 && picked === total) {
                        $all.addClass('is-selected').attr('aria-checked', 'true');
                        $box.text('✓');
                    } else if (picked > 0) {
                        $all.addClass('is-partial').attr('aria-checked', 'mixed');
                        $box.text('–');
                    } else {
                        $all.attr('aria-checked', 'false');
                        $box.text('✓');
                    }
                }

                function syncModePrompt() {
                    var $wrap = $('#quick-task-mode-wrap');
                    if (selected.size > 1) {
                        $wrap.removeClass('d-none');
                        var mode = $wrap.find('input[name="quick_task_mode"]:checked').val();
                        $('#quick_split_tasks').prop('disabled', mode !== 'split');
                        return;
                    }
                    $wrap.addClass('d-none').removeClass('is-invalid');
                    $wrap.find('input[name="quick_task_mode"]').prop('checked', false);
                    $('#quick_split_tasks').prop('disabled', true);
                }

                function updateLabel() {
                    var $lab = $('#quick_assignee_ms .quick-assignee-ms-label');
                    var $btn = $('#quick_assignee_ms_trigger');
                    syncSelectAll();
                    syncModePrompt();
                    if (selected.size === 0) {
                        $lab.text('Select assignees').removeClass('has-value').addClass('text-muted');
                        $btn.attr('title', 'Select assignees');
                        return;
                    }
                    $btn.removeClass('is-invalid');
                    var text = Array.from(selected.values()).join(', ');
                    $lab.text(text).addClass('has-value').removeClass('text-muted');
                    $btn.attr('title', text);
                }

                $list.on('click', '.quick-assignee-ms-item', function () {
                    var id = parseInt($(this).data('id'), 10);
                    var u = users.find(function (x) { return x.id === id; });
                    if (!u) return;
                    if (selected.has(id)) {
                        selected.delete(id);
                        $(this).removeClass('is-selected').attr('aria-selected', 'false');
                    } else {
                        selected.set(id, u.name);
                        $(this).addClass('is-selected').attr('aria-selected', 'true');
                    }
                    syncHidden();
                    updateLabel();
                });

                $('#quick_assignee_ms_select_all').on('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var $vis = visibleItems();
                    if (!$vis.length) return;
                    var allOn = $vis.filter('.is-selected').length === $vis.length;
                    $vis.each(function () {
                        var id = parseInt($(this).data('id'), 10);
                        var u = users.find(function (x) { return x.id === id; });
                        if (!u) return;
                        if (allOn) {
                            selected.delete(id);
                            $(this).removeClass('is-selected').attr('aria-selected', 'false');
                        } else if (!selected.has(id)) {
                            selected.set(id, u.name);
                            $(this).addClass('is-selected').attr('aria-selected', 'true');
                        }
                    });
                    syncHidden();
                    updateLabel();
                });

                $('#quick-task-mode-wrap').on('change', 'input[name="quick_task_mode"]', function () {
                    $('#quick-task-mode-wrap').removeClass('is-invalid');
                    $('#quick_split_tasks').prop('disabled', $(this).val() !== 'split');
                });

                $('#quick_assignee_ms_search').on('input', function () {
                    var q = $(this).val().toLowerCase().trim();
                    $list.find('.quick-assignee-ms-item').each(function () {
                        var text = $(this).text().toLowerCase();
                        $(this).toggleClass('is-hidden', q.length > 0 && text.indexOf(q) === -1);
                    });
                    syncSelectAll();
                });

                $('#quick_assignee_ms_trigger').on('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var $panel = $('#quick_assignee_ms_panel');
                    if ($panel.hasClass('is-open')) {
                        closeQuickAssigneePanel();
                    } else {
                        openQuickAssigneePanel();
                    }
                });

                $(document).on('mousedown.quickAssigneeMs', function (e) {
                    if (!$('#quick_assignee_ms_panel').hasClass('is-open')) return;
                    if ($(e.target).closest('#quick_assignee_ms').length) return;
                    closeQuickAssigneePanel();
                });

                $(window).on('resize.quickAssigneeMs scroll.quickAssigneeMs', function () {
                    if ($('#quick_assignee_ms_panel').hasClass('is-open')) {
                        positionQuickAssigneePanel();
                    }
                });

                $('#floating-task-form').on('scroll.quickAssigneeMs', function () {
                    if ($('#quick_assignee_ms_panel').hasClass('is-open')) {
                        positionQuickAssigneePanel();
                    }
                });

                window.resetQuickTaskAssignees = function () {
                    selected.clear();
                    $list.find('.quick-assignee-ms-item').removeClass('is-selected').attr('aria-selected', 'false');
                    syncHidden();
                    updateLabel();
                };

                window.setQuickTaskAssignees = function (ids) {
                    selected.clear();
                    $list.find('.quick-assignee-ms-item').removeClass('is-selected').attr('aria-selected', 'false');
                    (ids || []).forEach(function (raw) {
                        var id = parseInt(raw, 10);
                        if (!id) return;
                        var u = users.find(function (x) { return x.id === id; });
                        if (!u) return;
                        selected.set(id, u.name);
                        $list.find('.quick-assignee-ms-item[data-id="' + id + '"]').addClass('is-selected').attr('aria-selected', 'true');
                    });
                    syncHidden();
                    updateLabel();
                };
            })();

            // Close floating task form
            function closeTaskForm() {
                closeQuickAssigneePanel();
                $('#floating-task-form').css('right', getTaskFormClosedOffset());
                $('#task-form-backdrop').fadeOut(300);
                $('body').removeClass('task-form-open');
                $('body').css('overflow', 'auto');
                clearTimeout(hideTaskFormTimer);
                hideTaskFormTimer = setTimeout(function () {
                    $('#floating-task-form').hide();
                }, 320);
            }

            $('#close-task-form-btn').on('click', closeTaskForm);
            $('#task-form-backdrop').on('click', closeTaskForm);

            // Keep closed position in sync when viewport changes.
            $(window).on('resize', function() {
                if (!$('body').hasClass('task-form-open')) {
                    $('#floating-task-form').css('right', getTaskFormClosedOffset());
                }
            });
            
            // Close on Escape key (assignee panel first, then whole form)
            $(document).on('keydown', function(e) {
                if (e.key !== 'Escape' || !$('body').hasClass('task-form-open')) return;
                if ($('#quick_assignee_ms_panel').hasClass('is-open')) {
                    closeQuickAssigneePanel();
                    return;
                }
                closeTaskForm();
            });

            // Keep modal closed on first load and browser page restore.
            ensureTaskFormClosed();
            window.addEventListener('pageshow', ensureTaskFormClosed);

            // Toggle more fields in quick form
            $('#toggle-quick-more-fields').on('click', function() {
                $('#quick-additional-fields').slideToggle(200);
                const icon = $('#quick-toggle-icon');
                const btn = $(this);
                
                if (icon.hasClass('mdi-chevron-down')) {
                    icon.removeClass('mdi-chevron-down').addClass('mdi-chevron-up');
                    btn.html('<i class="mdi mdi-chevron-up" id="quick-toggle-icon"></i> Hide Fields');
                } else {
                    icon.removeClass('mdi-chevron-up').addClass('mdi-chevron-down');
                    btn.html('<i class="mdi mdi-chevron-down" id="quick-toggle-icon"></i> More Fields');
                }
            });

            function validateQuickTaskRequiredPeople() {
                var hasAssignees = $('#quick_assignee_hidden_wrap input[name="assignee_ids[]"]').length > 0;
                if (!hasAssignees) {
                    alert('Please select at least one assignee.');
                    $('#quick_assignee_ms_trigger').addClass('is-invalid');
                    openQuickAssigneePanel();
                    return false;
                }
                $('#quick_assignee_ms_trigger').removeClass('is-invalid');

                var assignorId = $.trim($('#quick_assignor_id').val() || '');
                if (!assignorId) {
                    alert('Please select an assignor.');
                    var $assignor = $('#quick_assignor_id');
                    $assignor.addClass('is-invalid');
                    if ($assignor.is('select')) {
                        $assignor.trigger('focus');
                    }
                    return false;
                }
                $('#quick_assignor_id').removeClass('is-invalid');

                var assigneeCount = $('#quick_assignee_hidden_wrap input[name="assignee_ids[]"]').length;
                if (assigneeCount > 1) {
                    var mode = $('input[name="quick_task_mode"]:checked').val();
                    if (!mode) {
                        alert('More than one assignee is selected. Choose whether this task is Joint or Split.');
                        $('#quick-task-mode-wrap').addClass('is-invalid');
                        var modeEl = document.getElementById('quick-task-mode-wrap');
                        if (modeEl && modeEl.scrollIntoView) {
                            modeEl.scrollIntoView({ block: 'nearest' });
                        }
                        return false;
                    }
                    $('#quick_split_tasks').prop('disabled', mode !== 'split');
                } else {
                    $('#quick_split_tasks').prop('disabled', true);
                }
                return true;
            }

            $('#quick_assignor_id').on('change input', function () {
                if ($.trim($(this).val() || '')) {
                    $(this).removeClass('is-invalid');
                }
            });

            function syncQuickTaskFreqHint() {
                var hasRecurring = $('input[name="task_frequency[]"]:checked')
                    .filter(function () { return $(this).val() !== 'one_time'; })
                    .length > 0;
                $('.quick-task-freq-hint').toggleClass('d-none', !hasRecurring);
            }

            $(document).on('change', 'input[name="task_frequency[]"]', function () {
                // Keep at least one option selected (default back to One Time).
                if ($('input[name="task_frequency[]"]:checked').length === 0) {
                    $('input[name="task_frequency[]"][value="one_time"]').prop('checked', true);
                }
                syncQuickTaskFreqHint();
            });

            window.resetQuickTaskFrequency = function () {
                $('input[name="task_frequency[]"]').prop('checked', false);
                $('input[name="task_frequency[]"][value="one_time"]').prop('checked', true);
                syncQuickTaskFreqHint();
            };

            function quickTaskTitles() {
                var titles = [];
                $('#quick-task-title-list .quick-task-title-input').each(function () {
                    var value = $.trim($(this).val() || '');
                    if (value) titles.push(value);
                });
                return titles;
            }

            function validateQuickTaskTitles() {
                if (quickTaskTitles().length === 0) {
                    alert('Please enter a task title.');
                    var $empty = $('#quick-task-title-list .quick-task-title-input').filter(function () {
                        return $.trim($(this).val() || '') === '';
                    }).first();
                    ($empty.length ? $empty : $('#quick_title')).trigger('focus');
                    return false;
                }
                return true;
            }

            function addQuickTaskTitleRow() {
                var $row = $('<div/>', { 'class': 'quick-task-title-row d-flex align-items-center gap-1' });
                var $input = $('<input/>', {
                    type: 'text',
                    'class': 'form-control quick-task-title-input',
                    name: 'titles[]',
                    placeholder: 'Enter Task'
                });
                $input.attr('style', $('#quick_title').attr('style') || '');
                var $remove = $('<button/>', {
                    type: 'button',
                    'class': 'btn btn-outline-danger quick-task-title-remove',
                    'aria-label': 'Remove task',
                    text: '×'
                });
                $row.append($input, $remove);
                $('#quick-task-title-list').append($row);
                $input.trigger('focus');
            }

            window.resetQuickTaskTitles = function () {
                $('#quick-task-title-list .quick-task-title-row').not(':first').remove();
                $('#quick_title').val('');
            };

            $('#quick-add-task-btn').on('click', function () {
                addQuickTaskTitleRow();
            });

            $('#quick-task-title-list').on('click', '.quick-task-title-remove', function () {
                $(this).closest('.quick-task-title-row').remove();
            });

            // ---- Screenshots: paste (snippet) + multi-file picker ----
            var quickShots = [];
            var QUICK_SHOT_MAX = 12;

            function syncQuickShotInput() {
                var input = document.getElementById('quick_screenshots_input');
                if (!input) return;
                try {
                    var dt = new DataTransfer();
                    quickShots.forEach(function (s) { dt.items.add(s.file); });
                    input.files = dt.files;
                } catch (err) {
                    // Very old browsers: files are still appended via FormData in AJAX submits.
                }
            }

            function renderQuickShots() {
                var $list = $('#quick_screenshot_list').empty();
                quickShots.forEach(function (s, i) {
                    var $t = $('<div class="quick-ss-thumb"/>');
                    $('<img alt="Screenshot"/>').attr('src', s.url).appendTo($t);
                    $('<button type="button" class="quick-ss-remove" title="Remove" data-index="' + i + '">&times;</button>').appendTo($t);
                    $list.append($t);
                });
                syncQuickShotInput();
            }

            function addQuickShot(file) {
                if (!file || !file.type || file.type.indexOf('image/') !== 0) return false;
                if (quickShots.length >= QUICK_SHOT_MAX) {
                    alert('You can attach up to ' + QUICK_SHOT_MAX + ' screenshots.');
                    return false;
                }
                quickShots.push({ file: file, url: URL.createObjectURL(file) });
                renderQuickShots();
                return true;
            }

            window.resetQuickTaskScreenshots = function () {
                quickShots.forEach(function (s) {
                    try { URL.revokeObjectURL(s.url); } catch (err) {}
                });
                quickShots = [];
                $('#quick_screenshot_picker').val('');
                renderQuickShots();
            };

            function handleQuickPaste(ev) {
                var cd = ev && ev.clipboardData;
                if (!cd || !cd.items) return false;
                var added = false;
                for (var i = 0; i < cd.items.length; i++) {
                    var item = cd.items[i];
                    if (item.kind === 'file' && item.type && item.type.indexOf('image/') === 0) {
                        var blob = item.getAsFile();
                        if (!blob) continue;
                        var ext = (blob.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                        var f = new File([blob], 'screenshot_' + Date.now() + '_' + i + '.' + ext, { type: blob.type || 'image/png' });
                        if (addQuickShot(f)) added = true;
                    }
                }
                if (added) ev.preventDefault();
                return added;
            }

            $('#quick_screenshot_picker').on('change', function () {
                var files = this.files || [];
                for (var i = 0; i < files.length; i++) addQuickShot(files[i]);
                this.value = '';
            });

            $('#quick_screenshot_list').on('click', '.quick-ss-remove', function (e) {
                e.preventDefault();
                var idx = parseInt($(this).attr('data-index'), 10);
                var s = quickShots[idx];
                if (s) {
                    try { URL.revokeObjectURL(s.url); } catch (err) {}
                    quickShots.splice(idx, 1);
                    renderQuickShots();
                }
            });

            $('#quick_screenshot_paste').on('click', function () { this.focus(); });
            $('#quick_screenshot_paste').on('paste', function (e) {
                handleQuickPaste(e.originalEvent || e);
                // Keep the box text unchanged (never let pasted content land inside it).
                e.preventDefault();
            });
            $('#quick_screenshot_paste').on('keydown', function (e) {
                // Allow paste / tab / navigation only; block typing into the box.
                if (e.ctrlKey || e.metaKey || e.key === 'Tab') return;
                e.preventDefault();
            });

            // Paste anywhere in the open panel (except inside text fields).
            $(document).on('paste.quickShots', function (e) {
                if (!$('body').hasClass('task-form-open') || !$('#floating-task-form').is(':visible')) return;
                var t = e.target;
                if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT')) return;
                if (t && t.id === 'quick_screenshot_paste') return;
                handleQuickPaste(e.originalEvent || e);
            });

            // form.reset() clears the hidden input; keep our list in step.
            $('#quick-task-form').on('reset', function () {
                setTimeout(function () { window.resetQuickTaskScreenshots(); }, 0);
            });

            // Handle form submission
            $('#quick-task-form').on('submit', function(e) {
                if (!validateQuickTaskTitles() || !validateQuickTaskRequiredPeople()) {
                    e.preventDefault();
                    return false;
                }

                // Override hidden fields if more fields values are provided
                const priorityOverride = $('select[name="priority_override"]').val();
                if (priorityOverride) {
                    $('input[name="priority"]').val(priorityOverride);
                }
                
                const tidOverride = $('input[name="tid_override"]').val();
                if (tidOverride) {
                    $('input[name="tid"]').val(tidOverride);
                }
            });

            function resetQuickTaskFormAfterSave() {
                var form = document.getElementById('quick-task-form');
                if (!form) {
                    return;
                }
                form.reset();
                if (typeof window.resetQuickTaskTitles === 'function') {
                    window.resetQuickTaskTitles();
                }
                if (typeof window.resetQuickTaskFrequency === 'function') {
                    window.resetQuickTaskFrequency();
                }
                $('input[name="priority"]').val('normal');
                var now = new Date();
                function pad(n) { return n < 10 ? '0' + n : '' + n; }
                var tidVal = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate()) + 'T' + pad(now.getHours()) + ':' + pad(now.getMinutes());
                $('input[name="tid"]').val(tidVal);
                $('input[name="tid_override"]').val(tidVal);
                $('select[name="priority_override"]').val('normal');
                $('#quick_etc_minutes').val('10');
                if (typeof window.resetQuickTaskAssignees === 'function') {
                    window.resetQuickTaskAssignees();
                }
                $('#quick-additional-fields').hide();
                $('#toggle-quick-more-fields').html('<i class="mdi mdi-chevron-down" id="quick-toggle-icon"></i> More');
                closeQuickAssigneePanel();
            }

            function submitQuickTaskAjax(extraFields, $btn) {
                var $form = $('#quick-task-form');
                if (!validateQuickTaskTitles() || !validateQuickTaskRequiredPeople()) {
                    return;
                }
                var priorityOverride = $('select[name="priority_override"]').val();
                if (priorityOverride) {
                    $('input[name="priority"]').val(priorityOverride);
                }
                var tidOverride = $('input[name="tid_override"]').val();
                if (tidOverride) {
                    $('input[name="tid"]').val(tidOverride);
                }

                var formData = new FormData($form[0]);
                Object.keys(extraFields || {}).forEach(function (key) {
                    formData.append(key, extraFields[key]);
                });

                $('#quick-task-success-alert').addClass('d-none').empty();
                clearTimeout(window.__quickTaskAlertTimer);

                var $busy = $('#quick-task-header-submit, #quick-task-save-create-more-btn, #quick-task-create-channel-btn');
                $busy.prop('disabled', true);
                fetch($form.attr('action'), {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin'
                }).then(function (res) {
                    var ct = res.headers.get('content-type') || '';
                    if (res.status === 422) {
                        return res.json().then(function (err) {
                            var msg = 'Validation failed.';
                            if (err.errors) {
                                msg = Object.values(err.errors).flat().join('\n');
                            }
                            alert(msg);
                        });
                    }
                    if (!res.ok) {
                        alert('Could not save task. Please try again.');
                        return;
                    }
                    if (ct.indexOf('application/json') === -1) {
                        window.location.reload();
                        return;
                    }
                    return res.json().then(function (data) {
                        var msg = (data && data.message) ? data.message : 'Task generated successfully!';
                        var $alert = $('#quick-task-success-alert');
                        $alert.text(msg).removeClass('d-none');
                        resetQuickTaskFormAfterSave();
                        if (window.toastr && typeof toastr.success === 'function') {
                            toastr.success(msg);
                        }
                        clearTimeout(window.__quickTaskAlertTimer);
                        window.__quickTaskAlertTimer = setTimeout(function () {
                            $alert.addClass('d-none').empty();
                        }, 8000);
                    });
                }).catch(function () {
                    alert('Network error. Please try again.');
                }).finally(function () {
                    $busy.prop('disabled', false);
                    if ($btn) {
                        $btn.prop('disabled', false);
                    }
                });
            }

            $('#quick-task-save-create-more-btn').on('click', function () {
                submitQuickTaskAjax({ quick_create_more: '1' }, $(this));
            });

            $('#quick-task-create-channel-btn').on('click', function () {
                if (!validateQuickTaskTitles() || !validateQuickTaskRequiredPeople()) {
                    return;
                }
                if (!confirm('Create this task for every active channel? Group will be each channel name.')) {
                    return;
                }
                submitQuickTaskAjax({
                    quick_create_more: '1',
                    create_for_all_channels: '1'
                }, $(this));
            });
        });
    </script>
    @endunless

    @yield('modal')

    @include('layouts.shared/right-sidebar')
    
    <!-- Mobile Bottom Navigation -->
    @unless($hideInventSidebar ?? false)
    @include('layouts.mobile-bottom-nav')
    @endunless

    @include('layouts.shared/footer-scripts')

    {{-- Shared SP (Standard Price) box for all LMP competitor modals --}}
    <script src="{{ asset('js/lmp-modal-sp.js') }}"></script>
    {{-- Global: enlarge product thumbnails on hover --}}
    <script src="{{ asset('js/image-hover-preview.js') }}?v=20261124f"></script>

    @vite(['resources/js/layout.js', 'resources/js/main.js'])

    {{-- Shared DAR quick-entry modal (opened from the topbar on every page).
         Included after Vite so jQuery/Bootstrap are ready, and before the page's
         own script-after-vite so window.DarModal is defined first. --}}
    @include('layouts.shared.dar-modal')
    @auth
        @include('layouts.shared.my-review-modal')
    @endauth

    {{-- Shared "Add Scope of Improvement" modal (opened from the topbar
         Ideas / Activity buttons on every page). --}}
    @include('layouts.shared.scope-of-improvement-modal')
    @include('layouts.shared.announcement-board-modal')
    @include('layouts.shared.rr-topbar-modal')

    {{-- Floating "Request a meeting" icon (every page; opt out with 'hideMeetingFab' => true) --}}
    @include('layouts.shared.meeting-request-fab')

    {{-- Floating "KPI" icon (every page; opt out with 'hideKpiFab' => true) --}}
    @include('layouts.shared.kpi-fab')

    {{-- Floating "Salary" icon (every page; opt out with 'hideSalaryFab' => true) --}}
    @include('layouts.shared.salary-fab')

    {{-- Floating "Penalty" icon (every page; opt out with 'hidePenaltyFab' => true) --}}
    @include('layouts.shared.penalty-fab')

    {{-- Floating "SOP" icon: SOP / Do's / Don'ts of the current page (every page; opt out with 'hideSopFab' => true) --}}
    @include('layouts.shared.sop-fab')

    {{-- Floating "Rule Book" icon: all rules + presentation mode; only President / Software 5 can edit (opt out with 'hideRuleBookFab' => true) --}}
    @include('layouts.shared.rule-book-fab')

    {{-- Floating "PFMS" icon: the user's Task Summary link; left of Rules (every page; opt out with 'hidePfmsFab' => true) --}}
    @include('layouts.shared.pfms-fab')

    {{-- Shared dock that lays the four floating buttons above out in a wrapping row (must come after them) --}}
    @include('layouts.shared.fab-dock')

    {{-- Runs after Vite so jQuery matches head.js; DataTables and similar plugins attach here --}}
    @yield('script-after-vite')

    @include('components.ai-chat-widget')
    
    <!-- Single Invent PWA service worker. HTML/JSON/chat APIs are never cached. -->
    <script>
        window.__inventPwaInstall = null;
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).catch(function() {});
            });
            navigator.serviceWorker.addEventListener('message', function (event) {
                if (!event.data || event.data.type !== 'APP_UPDATED') return;
                try {
                    if (sessionStorage.getItem('invent-sw') === event.data.cache) return;
                    sessionStorage.setItem('invent-sw', event.data.cache);
                } catch (e) {}
                window.location.reload();
            });
        }

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            window.__inventPwaInstall = e;
            window.dispatchEvent(new CustomEvent('invent-pwa-install-ready'));
        });

        function installPWA() {
            var promptEvent = window.__inventPwaInstall;
            if (!promptEvent) return Promise.resolve(false);
            promptEvent.prompt();
            return promptEvent.userChoice.then(function (choice) {
                window.__inventPwaInstall = null;
                return choice.outcome === 'accepted';
            });
        }
    </script>
    {{-- Image Master background uploads: hands files to the service worker and shows progress on every page. --}}
    @auth
        <script src="{{ asset('js/im-bg-upload.js') }}?v={{ @filemtime(public_path('js/im-bg-upload.js')) ?: 1 }}"></script>
    @endauth
    @include('partials.clear-browser-cache-on-login')
    @auth
        @include('partials.user-incentives')
        @include('partials.overdue-nudge-modal')
        @include('partials.dar-logout-nudge-modal')
        @include('partials.tat-nudge-modal')
        @include('partials.follow-up-nudge-modal')
        @include('partials.department-feedback-modal')
        @include('partials.dynamic-message-modal')
        @if(!empty($agent_update_available))
            @include('partials.attendance-agent-update-modal')
        @endif
    @endauth
    @include('partials.tabulator-column-box-global')
    @auth
        @if(request()->is(
            'amazon-tabulator-view',
            'ebay-tabulator-view',
            'ebay2-tabulator-view',
            'ebay2op-tabulator-view',
            'ebay3-tabulator-view',
            'shopify-b2c-pricing',
            'shopify-openbox-analytics',
            'shopify-b2b-pricing',
            'macys-pricing',
            'depop/pricing',
            'vinted/analytics',
            'purchasing-power-pricing',
            'wayfair-pricing',
            'reverb-pricing',
            'topdawg-pricing',
            'new-temuone',
            'new-temu2',
            'temu3-decrease',
            'doba-tabulator',
            'doba-tabulator-withoutship',
            'walmart-sheet-upload',
            'walmart-tabulator-view',
            'aliexpress-pricing',
            'alibaba-analytics',
            'faire-pricing',
            'tiktok-pricing',
            'tiktok-2-pricing',
            'mercari-with-ship-tabulator-view',
            'mercari-without-ship-tabulator-view',
            'fb-marketplace-tabulator-view',
            'pls-pricing',
            'instagram/analytics',
            'offerup/analytics',
            'dhgate/analytics',
            'cjdropshipping/analytics',
            'bestbuy-pricing',
            'newegg-pricing-view',
            'newegg-b2b-pricing',
            'shein-pricing'
        ))
            @include('partials.analytics-inv-history')
        @endif
    @endauth
</body>

</html>
