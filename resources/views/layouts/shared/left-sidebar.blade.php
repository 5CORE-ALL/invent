<!-- ========== Left Sidebar Start ========== -->
<div class="leftside-menu">

    <!-- Brand Logo Light (PRODUCT MANAGER text removed) -->
    <a href="javascript:void(0)" class="logo logo-light sidebar-logo-static" aria-label="Application logo">
        <span class="logo">
            @include('layouts.shared.brand-wordmark')
        </span>
    </a>

    <div class="side-nav-title m-2 sidebar-menu-search-wrap">
        <input type="text" placeholder="Quick Search..." class="form-control form-control-sm" id="searchMenuItem" autocomplete="off" />
    </div>


    <!-- Brand Logo Dark -->
    <a href="javascript:void(0)" class="logo logo-dark sidebar-logo-static" aria-label="Application logo">
        <span class="logo">
            @include('layouts.shared.brand-wordmark')
        </span>
    </a>

    <!-- Sidebar -left -->
    <div class="h-100" id="leftside-menu-container" data-simplebar>
        <!--- Sidemenu -->
        <ul class="side-nav">



            <li class="side-nav-title">Main</li>

            <li class="side-nav-item">
                <a href="{{ route('excel.index') }}" class="side-nav-link {{ request()->routeIs('excel.*') && ! request()->routeIs('excel.ebay*') ? 'active' : '' }}">
                    <i class="ri-file-excel-2-line"></i>
                    <span>eBay LQS</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('benchmarks.index') }}" class="side-nav-link {{ request()->routeIs('benchmarks.*') && ! request()->routeIs('benchmarks.ebay*') ? 'active' : '' }}">
                    <i class="ri-bar-chart-grouped-line"></i>
                    <span>Benchmarks</span>
                </a>
            </li>

            @foreach (['ebay2' => 'eBay 2', 'ebay3' => 'eBay 3'] as $lqsAcc => $lqsLabel)
            <li class="side-nav-item">
                <a href="{{ route('excel.'.$lqsAcc.'.index') }}" class="side-nav-link {{ request()->routeIs('excel.'.$lqsAcc.'.*') ? 'active' : '' }}">
                    <i class="ri-file-excel-2-line"></i>
                    <span>{{ $lqsLabel }} Listing Quality Report</span>
                </a>
            </li>
            <li class="side-nav-item">
                <a href="{{ route('benchmarks.'.$lqsAcc.'.index') }}" class="side-nav-link {{ request()->routeIs('benchmarks.'.$lqsAcc.'.*') ? 'active' : '' }}">
                    <i class="ri-bar-chart-grouped-line"></i>
                    <span>{{ $lqsLabel }} Benchmarks</span>
                </a>
            </li>
            @endforeach

            {{-- Tasks --}}
            @php $tasksMenuOpen = request()->routeIs('incentives.*') || request()->routeIs('meetings.*') || request()->routeIs('tasks.overdueRules') || request()->routeIs('tasks.missed'); @endphp
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#actionManager" aria-expanded="{{ $tasksMenuOpen ? 'true' : 'false' }}" aria-controls="actionManager"
                    class="side-nav-link {{ $tasksMenuOpen ? 'active' : '' }}">
                    <i class="ri-settings-3-line"></i>
                    <span>Tasks</span>
                    <span class="badge bg-danger rounded-pill ms-1" data-mrq-badge style="display:none">0</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ $tasksMenuOpen ? 'show' : '' }}" id="actionManager">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('tasks.automated') }}">
                                <i class="ri-robot-line me-2"></i>Tasks Automated
                            </a>
                        </li>
                        <li>
                            <a href="{{ url('tasks') }}">
                                <i class="ri-task-line me-2"></i>Tasks Manager
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tasks.overdueRules') }}" class="{{ request()->routeIs('tasks.overdueRules') ? 'active' : '' }}">
                                <i class="ri-alarm-warning-line me-2"></i>Task Overdue Rules
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tasks.upload') }}">
                                <i class="ri-upload-2-line me-2"></i>Tasks Upload
                            </a>
                        </li>
                        @if (\App\Support\TaskSummaryAccess::allows())
                        <li>
                            <a href="{{ route('tasks.summary') }}">
                                <i class="ri-file-list-3-line me-2"></i>Tasks Summary
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('team.view') }}" class="{{ request()->routeIs('team.view') ? 'active' : '' }}">
                                <i class="ri-team-line me-2"></i>Team View
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('meetings.index') }}" class="{{ request()->routeIs('meetings.index') || request()->routeIs('meetings.room') ? 'active' : '' }}">
                                <i class="ri-vidicon-line me-2"></i>Meeting Room
                                <span class="badge bg-danger rounded-pill ms-1" data-mrq-badge style="display:none">0</span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tasks.scoreHistory') }}" class="{{ request()->routeIs('tasks.scoreHistory') ? 'active' : '' }}">
                                <i class="ri-history-line me-2"></i>Score History
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('incentives.index') }}" class="{{ request()->routeIs('incentives.*') ? 'active' : '' }}">
                                <i class="ri-hand-coin-line me-2"></i>Incentives
                            </a>
                        </li>
                        <li>
                            <a href="{{ url('tasks/deleted') }}">
                                <i class="ri-delete-bin-line me-2"></i>Tasks Archived
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('tasks.missed') }}" class="{{ request()->routeIs('tasks.missed') ? 'active' : '' }}">
                                <i class="ri-close-circle-line me-2"></i>Missed Tasks
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('dar.index') }}">
                                <i class="ri-clipboard-line me-2"></i>Tasks DAR
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('daily-closeout.index') }}" class="{{ request()->routeIs('daily-closeout.*') ? 'active' : '' }}">
                                <i class="ri-calendar-check-line me-2"></i>Daily Closeout
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('announcements.index') }}" class="{{ request()->routeIs('announcements.*') ? 'active' : '' }}">
                                <i class="ri-megaphone-line me-2"></i>Announcement
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('dynamic-messages.index') }}" class="{{ request()->routeIs('dynamic-messages.*') ? 'active' : '' }}">
                                <i class="ri-mail-send-line me-2"></i>Dynamic Messages
                            </a>
                        </li>
                        @if(\App\Http\Controllers\DynamicMessageController::canManage())
                            <li>
                                <a href="{{ route('dynamic-tasks.index') }}" class="{{ request()->routeIs('dynamic-tasks.*') ? 'active' : '' }}">
                                    <i class="ri-task-line me-2"></i>Dynamic Tasks
                                </a>
                            </li>
                        @endif
                        <li>
                            <a href="{{ route('feedback.index') }}" class="{{ request()->routeIs('feedback.*') ? 'active' : '' }}">
                                <i class="ri-feedback-line me-2"></i>Feedback
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('chat.index') }}" class="{{ request()->routeIs('chat.*') ? 'active' : '' }}">
                                <i class="ri-chat-3-line me-2"></i>5Core Chat
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('drive.index') }}" class="side-nav-link {{ request()->routeIs('drive.*') ? 'active' : '' }}">
                    <i class="ri-hard-drive-2-line"></i>
                    <span>5Core Drive</span>
                </a>
            </li>

            @can('social_media.view')
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#socialMediaGroup" aria-expanded="{{ request()->routeIs('social-media.*') ? 'true' : 'false' }}"
                    aria-controls="socialMediaGroup" class="side-nav-link">
                    <i class="ri-share-line"></i>
                    <span>Social Media</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ request()->routeIs('social-media.*') ? 'show' : '' }}" id="socialMediaGroup">
                    <ul class="side-nav-second-level">
                        <li><a href="{{ route('social-media.studio') }}" class="{{ request()->routeIs('social-media.studio*') ? 'active' : '' }}">Studio ✨</a></li>
                        <li><a href="{{ route('social-media.dashboard') }}" class="{{ request()->routeIs('social-media.dashboard') ? 'active' : '' }}">Dashboard</a></li>
                        <li><a href="{{ route('social-media.accounts') }}" class="{{ request()->routeIs('social-media.accounts') ? 'active' : '' }}">Accounts</a></li>
                        <li><a href="{{ route('social-media.content') }}" class="{{ request()->routeIs('social-media.content*') ? 'active' : '' }}">Content</a></li>
                        <li><a href="{{ route('social-media.analytics') }}" class="{{ request()->routeIs('social-media.analytics') ? 'active' : '' }}">Analytics</a></li>
                        <li><a href="{{ route('social-media.executive') }}" class="{{ request()->routeIs('social-media.executive') ? 'active' : '' }}">Executive KPI</a></li>
                        @can('social_media.targets')
                        <li><a href="{{ route('social-media.targets') }}" class="{{ request()->routeIs('social-media.targets') ? 'active' : '' }}">Targets</a></li>
                        @endcan
                        @can('social_media.reports')
                        <li><a href="{{ route('social-media.reports') }}" class="{{ request()->routeIs('social-media.reports') ? 'active' : '' }}">Reports</a></li>
                        @endcan
                        <li><a href="{{ route('social-media.health') }}" class="{{ request()->routeIs('social-media.health') ? 'active' : '' }}">Sync / API Health</a></li>
                    </ul>
                </div>
            </li>
            @endcan

            {{-- Dashboard --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#dashBoardGroup" aria-expanded="false"
                    aria-controls="dashBoardGroup" class="side-nav-link">
                    <i class="ri-dashboard-line"></i>
                    <span>Dashboard</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="dashBoardGroup">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('all.marketplace.master') }}" class="{{ request()->routeIs('all.marketplace.master') ? 'active' : '' }}">
                                <i class="ri-file-line me-2"></i>Dashboard Active Channel
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('all.marketplace.master.c2c') }}" class="{{ request()->routeIs('all.marketplace.master.c2c') ? 'active' : '' }}">
                                <i class="ri-group-line me-2"></i>Active Channel C2C
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('yesterday.marketplace.master') }}" class="{{ request()->routeIs('yesterday.marketplace.master') ? 'active' : '' }}">
                                <i class="ri-calendar-check-line me-2"></i>Active Channel Yesterday
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('l7.marketplace.master') }}" class="{{ request()->routeIs('l7.marketplace.master') ? 'active' : '' }}">
                                <i class="ri-calendar-2-line me-2"></i>Active Channel 7 Days
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('any', 'index') }}">
                                <i class="ri-dashboard-3-line me-2"></i>Dashboard Main
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('advertisement.master') }}">
                                <i class="ri-megaphone-line me-2"></i>Dashboard Advertisement
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('crm.dashboard') }}">
                                <i class="ri-dashboard-line me-2"></i>Dashboard CRM
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('wms.dashboard') }}" class="{{ request()->routeIs('wms.dashboard') ? 'active' : '' }}">
                                <i class="ri-building-4-line me-2"></i>Dashboard WareHouse
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('account.health.master.channel.dashboard') }}" target="_blank">
                                <i class="ri-heart-pulse-line me-2"></i>Dashboard Account Health
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('kpi.shipping.tabulator') }}">
                                <i class="ri-truck-line me-2"></i>Dashboard Shipping
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('api.vs.sheet.tabulator') }}" class="side-nav-link">
                    <i class="ri-swap-line"></i>
                    <span>API Vs Sheet</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('sales.loss.order') }}" class="side-nav-link {{ request()->routeIs('sales.loss.order') || request()->routeIs('sales.loss.order.*') ? 'active' : '' }}">
                    <i class="ri-close-circle-line"></i>
                    <span>Sales Loss Order</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('gofo.exceptions') }}" class="side-nav-link {{ request()->routeIs('gofo.exceptions') || request()->routeIs('gofo.exceptions.*') ? 'active' : '' }}">
                    <i class="ri-error-warning-line"></i>
                    <span>GOFO Exceptions</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('sales.cancelled.order') }}" class="side-nav-link {{ request()->routeIs('sales.cancelled.order') || request()->routeIs('sales.cancelled.order.*') ? 'active' : '' }}">
                    <i class="ri-close-circle-line"></i>
                    <span>Cancelled Orders</span>
                </a>
            </li>

            @php
                $ofNavOpen = request()->routeIs('order.fulfillment') || request()->routeIs('order.fulfillment.delivered') || request()->routeIs('order.fulfillment.transit') || request()->routeIs('order.fulfillment.scan-pending') || request()->routeIs('order.fulfillment.unpaid') || request()->routeIs('order.fulfillment.pending') || request()->routeIs('order.fulfillment.create-orders') || request()->routeIs('veeqo.chargebacks') || request()->routeIs('return.label.pricing.check');
            @endphp
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#orderFulfillmentNav" aria-expanded="{{ $ofNavOpen ? 'true' : 'false' }}"
                    aria-controls="orderFulfillmentNav" class="side-nav-link">
                    <i class="ri-truck-line"></i>
                    <span>Order Fulfillment</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ $ofNavOpen ? 'show' : '' }}" id="orderFulfillmentNav">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('order.fulfillment') }}" class="{{ request()->routeIs('order.fulfillment') ? 'active' : '' }}">Orders <span class="badge rounded-pill of-nav-count" data-of-count="orders"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('order.fulfillment.pending') }}" class="{{ request()->routeIs('order.fulfillment.pending') ? 'active' : '' }}">Pending <span class="badge rounded-pill of-nav-count" data-of-count="pending"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('order.fulfillment.unpaid') }}" class="{{ request()->routeIs('order.fulfillment.unpaid') ? 'active' : '' }}">Unpaid <span class="badge rounded-pill of-nav-count" data-of-count="unpaid"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('order.fulfillment.scan-pending') }}" class="{{ request()->routeIs('order.fulfillment.scan-pending') ? 'active' : '' }}">Scan Pending <span class="badge rounded-pill of-nav-count" data-of-count="scan_pending"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('order.fulfillment.transit') }}" class="{{ request()->routeIs('order.fulfillment.transit') ? 'active' : '' }}">Transit <span class="badge rounded-pill of-nav-count" data-of-count="transit"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('order.fulfillment.delivered') }}" class="{{ request()->routeIs('order.fulfillment.delivered') ? 'active' : '' }}">Delivered <span class="badge rounded-pill of-nav-count" data-of-count="delivered"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('order.fulfillment.create-orders') }}" class="{{ request()->routeIs('order.fulfillment.create-orders') ? 'active' : '' }}">Create Orders <span class="badge rounded-pill of-nav-count" data-of-count="create_orders"></span></a>
                        </li>
                        <li>
                            <a href="{{ route('veeqo.chargebacks') }}" class="{{ request()->routeIs('veeqo.chargebacks') ? 'active' : '' }}">Shipping Chargebacks</a>
                        </li>
                        <li>
                            <a href="{{ route('return.label.pricing.check') }}" class="{{ request()->routeIs('return.label.pricing.check') ? 'active' : '' }}">Return Label Pricing Check</a>
                        </li>
                    </ul>
                </div>
            </li>

            @php
                $labelSpentOpen = request()->routeIs('veeqo.billing') || request()->routeIs('fourseller.orders.upload') || request()->routeIs('label.studio');
            @endphp
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#labelSpentNav" aria-expanded="{{ $labelSpentOpen ? 'true' : 'false' }}"
                    aria-controls="labelSpentNav" class="side-nav-link">
                    <i class="ri-price-tag-3-line"></i>
                    <span>Label Spent</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ $labelSpentOpen ? 'show' : '' }}" id="labelSpentNav">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('label.studio') }}" class="{{ request()->routeIs('label.studio') ? 'active' : '' }}">Label Studio (Buy Labels)</a>
                        </li>
                        <li>
                            <a href="{{ route('veeqo.billing') }}" class="{{ request()->routeIs('veeqo.billing') ? 'active' : '' }}">Shipping Received vs Spent</a>
                        </li>
                        <li>
                            <a href="{{ route('fourseller.orders.upload') }}" class="{{ request()->routeIs('fourseller.orders.upload') ? 'active' : '' }}">4Seller Orders Upload</a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('variations.verify.masters') }}" class="side-nav-link variations-verify-masters-nav">
                    <i class="ri-layout-grid-line"></i>
                    <span>Variations Verify Masters</span>
                    @php
                        $variationsVerifyMismatchTotal = \App\Http\Controllers\MarketPlace\VariationsVerifyMasterController::totalMismatchCountForSidebar();
                    @endphp
                    @if($variationsVerifyMismatchTotal > 0)
                        <span class="badge rounded-pill ms-auto variations-verify-mismatch-badge" title="Sum of Mismatch across all Listing Variation Verify channels">{{ number_format($variationsVerifyMismatchTotal) }}</span>
                    @endif
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('payments.verification') }}" class="side-nav-link {{ request()->routeIs('payments.verification') ? 'active' : '' }}">
                    <i class="ri-bank-line"></i>
                    <span>Payments Verification</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('promotions') }}" class="side-nav-link {{ request()->routeIs('promotions') ? 'active' : '' }}">
                    <i class="ri-price-tag-3-line"></i>
                    <span>Promotions</span>
                </a>
            </li>

            {{-- Marketplace Manager (Shopify ↔ marketplace sync hub) --}}
            <li class="side-nav-item">
                <a href="{{ route('marketplace.manager.index') }}" class="side-nav-link">
                    <i class="ri-links-line"></i>
                    <span>Marketplace Manager</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('supplier-portal.admin.index') }}" class="side-nav-link {{ request()->routeIs('supplier-portal.admin.*') ? 'active' : '' }}">
                    <i class="ri-building-2-line"></i>
                    <span>Supplier Portal</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('missing.listing') }}" class="side-nav-link missing-listing-nav {{ request()->routeIs('missing.listing') ? 'active' : '' }}">
                    <i class="ri-error-warning-line"></i>
                    <span>Missing Listing</span>
                    @php
                        $missingListingCount = \App\Support\Badges\AllMarketplaceMasterBadgeCalculator::missingLCountForSidebar();
                    @endphp
                    @if($missingListingCount > 0)
                        <span class="badge rounded-pill ms-auto missing-listing-badge" title="Missing L > 0: Missing L SKUs with inventory, summed over each channel listing page">{{ number_format($missingListingCount) }}</span>
                    @endif
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('marketplace.export') }}" class="side-nav-link {{ request()->routeIs('marketplace.export') ? 'active' : '' }}">
                    <i class="ri-file-excel-2-line"></i>
                    <span>Marketplace Export</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('missing.listing.c2c') }}" class="side-nav-link {{ request()->routeIs('missing.listing.c2c') ? 'active' : '' }}">
                    <i class="ri-group-line"></i>
                    <span>Missing Listing C2C</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('lmp.missing') }}" class="side-nav-link lmp-missing-nav">
                    <i class="ri-price-tag-3-line"></i>
                    <span>LMP Missing data</span>
                    @php
                        $lmpMissingSidebarCount = \App\Support\Marketplace\LmpMissingChannelCounts::cachedTotalOrZero();
                    @endphp
                    <span class="badge rounded-pill ms-auto lmp-missing-sidebar-badge" title="LMP M. total from analytics pages. NR channels are left out." @if($lmpMissingSidebarCount <= 0) style="display:none" @endif>{{ number_format($lmpMissingSidebarCount) }}</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('price.gt.lmp') }}" class="side-nav-link price-gt-lmp-nav">
                    <i class="ri-arrow-up-circle-line"></i>
                    <span>LMP Issues</span>
                    @php
                        $priceGtLmpSidebarCount = \App\Support\Marketplace\PriceGtLmpChannelCounts::cachedTotalOrZero();
                    @endphp
                    @if($priceGtLmpSidebarCount > 0)
                        <span class="badge rounded-pill ms-auto price-gt-lmp-sidebar-badge" title="LMP Issues live total (Price &gt; LMP)">{{ number_format($priceGtLmpSidebarCount) }}</span>
                    @endif
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('price.lt80.lmp') }}" class="side-nav-link price-lt80-lmp-nav">
                    <i class="ri-arrow-down-circle-line"></i>
                    <span>price &lt; 80% of LMP</span>
                    @php
                        $priceLt80LmpSidebarCount = \App\Support\Marketplace\PriceLt80LmpChannelCounts::cachedTotalOrZero();
                    @endphp
                    @if($priceLt80LmpSidebarCount > 0)
                        <span class="badge rounded-pill ms-auto price-lt80-lmp-sidebar-badge" title="price &lt; 80% of LMP (purple triangle) total from analytics pages">{{ number_format($priceLt80LmpSidebarCount) }}</span>
                    @endif
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('listing.manager') }}" class="side-nav-link">
                    <i class="ri-store-2-line"></i>
                    <span>Listing Manager</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('map.issues') }}" class="side-nav-link map-issues-nav">
                    <i class="ri-node-tree"></i>
                    <span>Missing Mapping</span>
                    @php
                        $mapIssuesNmapCount = \App\Support\Marketplace\MappingChannelCounts::cachedTotalOrZero();
                    @endphp
                    <span class="badge rounded-pill ms-auto map-issues-nmap-badge" title="Same total as the Missing Mapping page" @if($mapIssuesNmapCount <= 0) style="display:none" @endif>{{ number_format($mapIssuesNmapCount) }}</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/inactive-listings') }}" class="side-nav-link inactive-listings-nav">
                    <i class="ri-pause-circle-line"></i>
                    <span>Inactive Listings Compliance</span>
                    @php
                        $inactiveListingsCount = \App\Support\Marketplace\MappingChannelCounts::cachedCpInactiveTotalOrZero();
                    @endphp
                    <span class="badge rounded-pill ms-auto inactive-listings-badge" title="Inactive child SKUs (parents excluded from this count)" @if($inactiveListingsCount <= 0) style="display:none" @endif>{{ number_format($inactiveListingsCount) }}</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/linked-mismatch-sku') }}" class="side-nav-link linked-mismatch-sku-nav">
                    <i class="ri-links-line"></i>
                    <span>Linked mismatch SKU</span>
                    @php
                        $linkedMismatchSkuCount = \App\Support\Marketplace\MappingChannelCounts::cachedLinkedMismatchTotalOrZero();
                    @endphp
                    <span class="badge rounded-pill ms-auto linked-mismatch-sku-badge" title="Linked mismatch SKU inventory from all Marketplace Manager listings">{{ number_format($linkedMismatchSkuCount) }}</span>
                </a>
            </li>

            {{-- Audit --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#auditMaster" aria-expanded="false"
                    aria-controls="auditMaster" class="side-nav-link">
                    <i class="ri-file-search-line"></i>
                    <span>Audit</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="auditMaster">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('audit.master.cc.messages') }}">
                                <i class="ri-message-3-line me-2"></i>CC Messages Audit
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('audit.master.cc.return') }}">
                                <i class="ri-arrow-go-back-line me-2"></i>CC Return Audit
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('audit.master.cc.replacement') }}">
                                <i class="ri-refresh-line me-2"></i>CC Replacement Audit
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('audit.master.cc.shipping') }}">
                                <i class="ri-truck-line me-2"></i>CC Shipping Audit
                            </a>
                        </li>
                    </ul>
                </div>
            </li>


            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#channelSidebarPages" aria-expanded="false"
                    aria-controls="sidebarPages" class="side-nav-link">
                    <i class="ri-wallet-2-line"></i>
                    <span>Channel</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="channelSidebarPages">
                    <ul class="side-nav-second-level">
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#activeChannelMasyer" aria-expanded="false"
                                aria-controls="activeChannelMasyer">
                                <span>Channel Master</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="activeChannelMasyer">
                                <ul class="side-nav-third-level">

                                   
                                    <li>
                                        <a href="{{ route('opportunity.index') }}">Opportunities</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('application.approvals.index') }}">Application &
                                            Approvals</a>
                                    </li>
                                    <li>
                                        <a href=" {{ route('setup.account.index') }}">Setup Account & Shop</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li>
                            <a href="{{ route('promotion.master') }}">Promotion Master</a>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#account-health-group" aria-expanded="false"
                                aria-controls="account-health-group">
                                <span>Account Health</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="account-health-group">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('account.health.master.tabulator') }}">Health CC Message</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('customer.care.health.tabulator') }}">Health Customer Care</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('shipping.health.overview.tabulator') }}">Health Shipping</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('health.master') }}">Health Analysis</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li>
                            <a href="{{ route('odr.rate') }}">ODR Rate</a>
                        </li>
                        <li>
                            <a href="{{ route('fullfillment.rate') }}">Fulfillment Rate</a>
                        </li>
                        <li>
                            <a href="{{ route('valid.tracking.rate') }}">Valid Tracking Rate</a>
                        </li>
                        <li>
                            <a href="{{ route('late.shipment.rate') }}">Late Shipment</a>
                        </li>
                        <li>
                            <a href="{{ route('on.time.delivery.rate') }}">On Time Delivery</a>
                        </li>
                        <li>
                            <a href="{{ route('otd.report') }}">On Time Delivery Rate</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay1.late.shipment.report') }}">Late Shipment Report (eBay 1)</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay2.late.shipment.report') }}">Late Shipment Report (eBay 2)</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay3.late.shipment.report') }}">Late Shipment Report (eBay 3)</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay1.inr.report') }}">Item Not Received (eBay 1)</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay2.inr.report') }}">Item Not Received (eBay 2)</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay3.inr.report') }}">Item Not Received (eBay 3)</a>
                        </li>
                        <li>
                            <a href="{{ route('negative.seller.rate') }}">Negative Seller</a>
                        </li>
                        <li>
                            <a href="{{ route('a_z.claims.rate') }}">A-Z Claims</a>
                        </li>
                        <li>
                            <a href="{{ route('escalated.claims.tabulator') }}">Escalated Claims</a>
                        </li>
                        <li>
                            <a href="{{ route('voilation.rate') }}">Voilation/Compliance</a>
                        </li>
                        <li>
                            <a href="{{ route('refund.rate') }}">Refunds / Returns</a>
                        </li>

                        <li>
                            <a href="{{ route('traffic.master.list') }}">Traffic Master</a>
                        </li>
                        <li>
                            <a href="{{ route('expenses.master') }}">Expenses Analysis</a>
                        </li>
                        <li>
                            <a href="{{ route('channel.master', ['channels', 'returns-analysis']) }}">Listing
                                analysis</a>
                        </li>
                        <li>
                            <a href="{{ route('channel.master', ['channels', 'expenses-analysis']) }}">Shipping
                                analysis</a>
                        </li>
                    </ul>
                </div>
            </li>

            {{-- CRM --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#crmNav" aria-expanded="false" aria-controls="crmNav"
                    class="side-nav-link">
                    <i class="ri-customer-service-2-line"></i>
                    <span>CRM</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="crmNav">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('crm.follow-ups.index') }}">
                                <i class="ri-calendar-check-line me-2"></i>CRM Follow-ups
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('crm.shopify.customers.index') }}">
                                <i class="ri-store-2-line me-2"></i>CRM Shopify customers
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('crm.shopify.orders.index') }}">
                                <i class="ri-shopping-bag-3-line me-2"></i>CRM Shopify orders
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('google-maps-data-extractor.index') }}"
                                class="{{ request()->routeIs('google-maps-data-extractor.*') ? 'active' : '' }}">
                                <i class="ri-map-pin-line me-2"></i>CRM Data Extractor
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarCustomerCare" aria-expanded="false"
                    aria-controls="sidebarCustomerCare" class="side-nav-link">
                    <i class="ri-customer-service-2-line"></i>
                    <span>Customer Care</span>
                    @php
                        $ccMessagesPendingCount = \App\Models\CcMessagesPending::pendingTotal();
                    @endphp
                    @if($ccMessagesPendingCount > 0)
                        <span class="badge rounded-pill ms-auto cc-messages-pending-sidebar-badge" title="Messages pending">{{ number_format($ccMessagesPendingCount) }}</span>
                    @endif
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarCustomerCare">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('customer.care') }}">Overview</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.cc.messages.returns') }}">CC Message</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.inbox') }}">CC Inbox</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.report') }}">RETURNS REPORT</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.cc.shipping') }}">CC Shipping</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.refunds') }}">Refunds</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.faq.customers.index') }}"
                               class="{{ request()->routeIs('customer.care.faq.customers.*') ? 'active' : '' }}">
                                FAQ / FFP Customers
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.orders.on.hold') }}"
                               class="{{ request()->routeIs('customer.care.orders.on.hold') ? 'active' : '' }}">
                                Orders On Hold (CC Action)
                                @php
                                    $ordersOnHoldSidebarCount = \App\Support\Badges\CustomerCareBadgeCalculator::ordersOnHoldRowsCached();
                                @endphp
                                @if($ordersOnHoldSidebarCount > 0)
                                    <span class="badge bg-danger rounded-pill ms-auto" title="Orders On Hold (CC Action) rows">{{ number_format($ordersOnHoldSidebarCount) }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.mapping.software') }}"
                               class="{{ request()->routeIs('customer.care.mapping.software') ? 'active' : '' }}">Mapping / Software</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.qc.packing') }}">Issues QC / Packaging</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.qc.issues.supplier.wise') }}"
                               class="{{ request()->routeIs('customer.care.qc.issues.supplier.wise') ? 'active' : '' }}">QC / PKG Supplier Wise</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.label.issues') }}">Label/ Shipping Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.dispatch.issues') }}">All Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.dispatch.issues.only') }}">Dispatch Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.dispatch.carrier.and.claim') }}">Carrier Claims</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.dispatch.carrier.issue') }}">Carrier Scan Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.dispatch.chargeback.issues') }}">CC Chargeback</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.listing.errors.issues') }}">Listing Errors Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.pricing.issues') }}">Pricing Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.listing.issue') }}">Listing Issue</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.c.care.issues') }}">C-care Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.other.issues') }}">Other Issues</a>
                        </li>
                        <li>
                            <a href="{{ route('customer.care.followups') }}">Follow Up CC</a>
                        </li>
                        <li>
                            <a href="{{ route('incoming.view') }}">Incoming</a>
                        </li>
                        <li>
                            <a href="{{ route('claim.reimbursement') }}">Claim & Reimbursement</a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/cvr-master') }}" class="side-nav-link">
                    <i class="ri-file-line"></i>
                    <span>CVR Master</span>
                </a>
            </li>


            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#fbaPricingMaster" aria-expanded="false"
                    aria-controls="sidebarPages22" class="side-nav-link">
                    <i class="ri-user-line"></i>
                    <span>FBA Sales </span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="fbaPricingMaster">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ url('/fba-view-page') }}">FBA pricing</a>
                        </li>

                        <li>
                            <a href="{{ url('fba-dispatch-page') }}">FBA Dispatch</a>
                        </li>

                        <li>
                            <a href="{{ url('fba-ads-pt') }}">FBA Ads Performance</a>
                        </li>
                    </ul>
                </div>

            </li>

            {{-- Inv (was Inventory Management) --}}


            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#invsidebarPages" aria-expanded="false"
                    aria-controls="sidebarPages" class="side-nav-link">
                    <i class="ri-archive-drawer-line"></i>
                    <span>Inv</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="invsidebarPages">
                    <ul class="side-nav-second-level">

                        <li>
                            <a href="{{ route('view-inventory-data') }}">Inv Main</a>
                        </li>
                        <li>
                            <a href="{{ route('inv.under.30.days') }}">Inv&lt;30 Days</a>
                        </li>
                        <li>
                            <a href="{{ route('inv.days') }}">Inv Days</a>
                        </li>
                        <li>
                            <a href="{{ route('inv.change.l30') }}">Inv Change L30</a>
                        </li>
                        <li>
                            <a href="{{ route('inv.management.5core') }}">INV Management 5Core</a>
                        </li>
                        {{-- <li>
                            <a href="{{ route('inventory.manage.index') }}">
                                <i class="ri-stack-line me-1"></i>Inv Manage Inventory & Sync
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('inventory.import.index') }}">
                                <i class="ri-file-upload-line me-1"></i>Inv Shopify CSV Import
                            </a>
                        </li> --}}
                        <li>
                            <a href="{{ route('verify-adjust') }}">Inv Verifications & Adjustments</a>
                        </li>
                        <li>
                            <a href="{{ route('lost-gain') }}">Inv Lost/Gain</a>
                        </li>
                        <li>
                            <a href="{{ route('incoming.view') }}">Inv Incoming</a>
                        </li>
                        <li>
                            <a href="{{ route('incoming.return.view') }}">Inv Incoming Return</a>
                        </li>
                        <li>
                            <a href="{{ route('view-inventory-incoming-return-trash') }}">Inv View (Trash Godown)</a>
                        </li>
                        <li>
                            <a href="{{ route('view-inventory-incoming-return-open-box') }}">Inv View (Open Box Godown)</a>
                        </li>
                        <li>
                            <a href="{{ route('outgoing.view') }}">Inv Outgoing</a>
                        </li>
                        <li>
                            <a href="{{ route('spare.part.packaging') }}"
                               class="{{ request()->routeIs('spare.part.packaging') ? 'active' : '' }}">Spare / Parts / Packaging</a>
                        </li>
                        <li>
                            <a href="{{ route('stock.adjustment.view') }}">Inv Stock Adjustment</a>
                        </li>
                        <li>
                            <a href="{{ route('stock.transfer.view') }}">Inv Stock Transfer (WH)</a>
                        </li>
                        {{-- <li>
                            <a href="{{ route('stock.balance.view') }}">Inv Stock Balance / TRF</a>
                        </li> --}}

                        <li>
                            <a href="{{ url('stock-balance-tabulator') }}">Inv Stock Balance TRF</a>
                        </li>
                        <li>
                            <a href="{{ route('stock.balance.alternate') }}">Inv Stock Alternate</a>
                        </li>
                        <li>
                            <a href="{{ route('combo.trf') }}">Inv Combo TRF</a>
                        </li>
                        <li>
                            <a href="{{ route('incoming.orders.view') }}">Inv Incoming Orders</a>
                        </li>
                        {{-- <li>
                            <a href="#">Inv Trash Entries</a>
                        </li> --}}
                        <li>
                            <a href="#">Inv Pallete Sales</a>
                        </li>
                    </ul>
                </div>
            </li>

            {{-- Sales & History Reports --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#salesHistoryMenu" aria-expanded="false"
                    aria-controls="salesHistoryMenu" class="side-nav-link">
                    <i class="ri-bar-chart-box-line"></i>
                    <span>Sales & History Reports</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="salesHistoryMenu">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('inventory-history.index') }}">
                                <i class="ri-history-line me-2"></i>Inv History
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('shopify-orders.index') }}">
                                <i class="ri-shopping-cart-2-line me-2"></i>Sales by Source
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('shopify-raw-data.index') }}">
                                <i class="ri-database-2-line me-2"></i>All Orders
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('shopify.index') }}">
                                <i class="ri-shopify-line me-2"></i>Shopify Sales
                            </a>
                        </li>
                    </ul>
                </div>
            </li>

            {{-- Inv Warehouse --}}

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#waresidebarPages" aria-expanded="false"
                    aria-controls="sidebarPages" class="side-nav-link">
                    <i class="ri-building-4-line"></i>
                    <span>Inv Warehouse</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="waresidebarPages">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('list_all_warehouses') }}">Inv WH List All Warehouses</a>
                        </li>


                        <li>
                            <a href="#">Inv WH Inventory Locator</a>
                        </li>
                        <li>
                            <a href="#">Inv WH Transfers</a>
                        </li>
                        <li>
                            <a href="{{ route('showroom.godown') }}">Inv WH Main Godown</a>
                        </li>
                        <li>
                            <a href="{{ route('main.godown') }}">Inv WH Showroom Godown</a>
                        </li>
                        <li>
                            <a href="{{ route('returns.godown') }}">Inv WH Returns Godown</a>
                        </li>
                        <li>
                            <a href="{{ route('openbox.godown') }}">Inv WH Open Box Godown</a>
                        </li>
                        <li>
                            <a href="{{ route('useditem.godown') }}">Inv WH Used Item Godown</a>
                        </li>
                        <li>
                            <a href="{{ route('trash.godown') }} ">Inv WH Trash Godown</a>
                        </li>
                    </ul>
                </div>
            </li>

            {{-- Listing Master --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarListingMaster" aria-expanded="false" aria-controls="sidebarListingMaster" class="side-nav-link">
                    <i class="ri-list-check-2"></i>
                    <span>Listing Master</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarListingMaster">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('listing.master.amz.data') }}">Listing Amz Data</a>
                        </li>
                    </ul>
                </div>
            </li>

            {{-- Item Data of every marketplace: one page each, same page and functions as Ebay1 Data / Amz Data --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarChannelItemData" aria-expanded="false" aria-controls="sidebarChannelItemData" class="side-nav-link">
                    <i class="ri-database-2-line"></i>
                    <span>Channel Item Data</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarChannelItemData">
                    <ul class="side-nav-second-level">
                        <li><a href="{{ route('channel.item.data.master') }}">Channel Item Data Masters</a></li>
                        <li><a href="{{ route('amz.item.data') }}">Amz Data</a></li>
                        <li><a href="{{ route('ebay1.data') }}">Ebay1 Data</a></li>
                        <li><a href="{{ route('ebay2.item.data') }}">Ebay2 Data</a></li>
                        <li><a href="{{ route('ebay3.item.data') }}">Ebay3 Data</a></li>
                        <li><a href="{{ route('temu1.item.data') }}">Temu 1 Data</a></li>
                        <li><a href="{{ route('temu2.item.data') }}">Temu 2 Data</a></li>
                        <li><a href="{{ route('temu3.item.data') }}">Temu 3 Data</a></li>
                        <li><a href="{{ route('tiktok1.item.data') }}">TikTok 1 Data</a></li>
                        <li><a href="{{ route('tiktok2.item.data') }}">TikTok 2 Data</a></li>
                        @foreach (\App\Support\Marketplace\ChannelItemData::all() as $channelItemData)
                            <li><a href="{{ route($channelItemData['route']) }}">{{ $channelItemData['label'] }} Data</a></li>
                        @endforeach
                    </ul>
                </div>
            </li>

            {{-- Listing Mirror --}}
            <li class="side-nav-item">
                <a href="{{ route('listing-mirror.index') }}" class="side-nav-link">
                    <i class="ri-refresh-line"></i>
                    <span>Listing Mirror</span>
                </a>
            </li>

            {{-- LMP's Master --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#lmpsMaster" aria-expanded="{{ request()->is('std-pricing*', 'lmp-overall*', 'amz-competitor-analysis*') ? 'true' : 'false' }}" aria-controls="lmpsMaster"
                    class="side-nav-link">
                    <i class="ri-price-tag-3-line"></i>
                    <span>LMP's Master</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ request()->is('std-pricing*', 'lmp-overall*', 'amz-competitor-analysis*') ? 'show' : '' }}" id="lmpsMaster">
                   <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('lmp.overall') }}"
                                            class="{{ request()->is('lmp-overall*') ? 'active' : '' }}">
                                            LMP Overall
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('std.pricing') }}"
                                            class="{{ request()->is('std-pricing*') ? 'active' : '' }}">
                                            Std pricing
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.competitor.analysis') }}"
                                            class="{{ request()->is('amz-competitor-analysis*') ? 'active' : '' }}">
                                            Amz Competitor Analysis
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/amazon-search') }}"
                                            class="{{ request()->is('repricer/amazon-search*') ? 'active' : '' }}">
                                            Amz Competitor Discovery
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/ebay-search') }}"
                                            class="{{ request()->is('repricer/ebay-search*') ? 'active' : '' }}">
                                            eBay Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/reverb-search') }}"
                                            class="{{ request()->is('repricer/reverb-search*') ? 'active' : '' }}">
                                            Reverb Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/macy-search') }}"
                                            class="{{ request()->is('repricer/macy-search*') ? 'active' : '' }}">
                                            Macy's Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/bestbuy-search') }}"
                                            class="{{ request()->is('repricer/bestbuy-search*') ? 'active' : '' }}">
                                            Best Buy Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/google-search') }}"
                                            class="{{ request()->is('repricer/google-search*') ? 'active' : '' }}">
                                            Google Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/tiktok-search') }}"
                                            class="{{ request()->is('repricer/tiktok-search*') ? 'active' : '' }}">
                                            TikTok Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/shein-search') }}"
                                            class="{{ request()->is('repricer/shein-search*') ? 'active' : '' }}">
                                            Shein Competitors
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/repricer/amz-comp-jungle') }}"
                                            class="{{ request()->is('repricer/amz-comp-jungle*') ? 'active' : '' }}">
                                            Amz Comp Jungle
                                        </a>
                                    </li>
                                </ul>
                </div>
            </li>

            {{-- ── Facebook ─────────────────────────────────────── --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarFacebookSheets" aria-expanded="false"
                    aria-controls="sidebarFacebookSheets" class="side-nav-link">
                    <i class="ri-facebook-circle-line"></i>
                    <span>Facebook</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarFacebookSheets">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('facebook.all.ads.sheet') }}">Meta Ads All</a>
                        </li>
                        <li>
                            <a href="{{ route('facebook.ads.audit') }}">Facebook Ads Audit</a>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarFacebookAdsTypes" aria-expanded="false"
                                aria-controls="sidebarFacebookAdsTypes">
                                <span>Facebook</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarFacebookAdsTypes">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('facebook.ads.channel') }}">All</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('facebook.ads.channel.group.video') }}">G Video</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('facebook.ads.channel.group.carousal') }}">G Carousal</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('facebook.ads.channel.parent.video') }}">P Video</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('facebook.ads.channel.parent.carousal') }}">P Carousal</a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarInstagramAdsTypes" aria-expanded="false"
                                aria-controls="sidebarInstagramAdsTypes">
                                <span>Instagram</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarInstagramAdsTypes">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('instagram.ads.channel') }}">All</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.ads.channel.group.video') }}">G Video</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.ads.channel.group.carousal') }}">G Carousal</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.ads.channel.parent.video') }}">P Video</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.ads.channel.parent.carousal') }}">P Carousal</a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                        <li>
                            <a href="{{ route('facebook.video.ads.sheet') }}">Facebook Video Ads Sheet</a>
                        </li>
                        <li>
                            <a href="{{ route('facebook.carousal.ads.sheet') }}">Facebook Carousal Ads Sheet</a>
                        </li>
                        <li>
                            <a href="{{ route('music.store.ads.sheet') }}">Music Store</a>
                        </li>
                        <li>
                            <a href="{{ route('music.school.ads.sheet') }}">Music School</a>
                        </li>
                        @foreach (\App\Models\FacebookB2bB2cOption::options() as $b2bOpt)
                            @php
                                $b2bHref = match ($b2bOpt) {
                                    'B2B' => route('b2b.ads.sheet'),
                                    'B2C' => route('b2c.ads.sheet'),
                                    default => route('b2b.b2c.ads.sheet', ['option' => \App\Models\FacebookAllAdsSheet::b2bSlug($b2bOpt)]),
                                };
                            @endphp
                            <li>
                                <a href="{{ $b2bHref }}">{{ $b2bOpt }}</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </li>

            {{-- ── TikTok ───────────────────────────────────────── --}}
            <li class="side-nav-item">
                <a href="{{ route('tiktok.video.ads') }}" class="side-nav-link">
                    <i class="ri-music-2-line"></i>
                    <span>TikTok Video Ads</span>
                </a>
            </li>

            {{-- ── YouTube ──────────────────────────────────────── --}}
            <li class="side-nav-item">
                <a href="{{ route('youtube.video.ads') }}" class="side-nav-link">
                    <i class="ri-youtube-line"></i>
                    <span>YouTube Video Ads</span>
                </a>
            </li>

            {{-- ── Video Ads Master (Tabulator sheet — own controller) ── --}}
            <li class="side-nav-item">
                <a href="{{ route('video.ads.master') }}" class="side-nav-link">
                    <i class="ri-video-add-line"></i>
                    <span>Video Request & Check</span>
                </a>
            </li>

            {{-- ── Ads Masters (cross-channel rollup dashboards) ── --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarAdsMastersList" aria-expanded="false"
                    aria-controls="sidebarAdsMastersList" class="side-nav-link">
                    <i class="ri-bar-chart-grouped-line"></i>
                    <span>Ads Masters</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarAdsMastersList">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('shopify.ads.master') }}">Shopify Ads Dashboard</a>
                        </li>
                        <li>
                            <a href="{{ route('shopify.ads.master.duplicate') }}">Social Media Ads Manager</a>
                        </li>
                        <li>
                            <a href="{{ route('advertisement.variations.ads') }}">Variations Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('chatgpt.ads') }}">ChatGPT Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('chatgpt.ads.raw') }}">ChatGPT Ads Raw Data</a>
                        </li>
                        <li>
                            <a href="{{ route('pinterest.ads') }}">Pinterest Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('reddit.ads') }}">Reddit Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('fb.shop.ads') }}">FB Shop Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('topdawg.ads') }}">TopDawg Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('depop.ads') }}">Depop Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('tiktok.dashboard') }}">Tiktok 1 shop GMV</a>
                        </li>
                        <li>
                            <a href="{{ route('tiktok2.dashboard') }}">Tiktok 2 shop GMV</a>
                        </li>
                        <li>
                            <a href="{{ route('tiktok1.website') }}">TikTok 1 Website</a>
                        </li>
                        {{-- Ads Masters: channel ads groups (links only show when their route exists) --}}
                        @php
                            $adsMasterGroups = [
                                'AmazonAds' => ['Amazon Ads', [
                                    'amazon.ads.all' => 'Ads All Amz',
                                    'amazon.ads.audit' => 'Ads Audit Amz',
                                    'amazon.ads.missing' => 'Amz Missing Ads',
                                    'amazon.ads.categories' => 'Ads Categories Amz',
                                    'amazon.ads.fbm-targeting' => 'Keyword Targeting',
                                    'amazon.ads.campaign-link.index' => 'Campaign Link Amz',
                                    'amazon.ads.negative-link.index' => 'Negative Link Amz',
                                    'amazon.pink.dil.kw.ads' => 'Amz Pink Dil KW Ads',
                                    'amazon.pink.dil.pt.ads' => 'Amz Pink Dil PT Ads',
                                    'amazon-sp.amz-utilized-bgt-kw' => 'Amz KW Over Utilized',
                                    'amazon-sp.amz-under-utilized-bgt-kw' => 'Amz KW Under Utilized',
                                    'amazon.amz-correctly-utilized-bgt-kw' => 'Amz KW Correctly Utilized',
                                    'amazon-sp.amz-utilized-bgt-pt' => 'Amz PT Over Utilized',
                                    'amazon-sp.amz-under-utilized-bgt-pt' => 'Amz PT Under Utilized',
                                    'amazon.amz-correctly-utilized-bgt-pt' => 'Amz PT Correctly Utilized',
                                    'amazon-sb.amz-utilized-bgt-hl' => 'Amz HL Over Utilized',
                                    'amazon-sb.amz-under-utilized-bgt-hl' => 'Amz HL Under Utilized',
                                    'amazon.amz-correctly-utilized-bgt-hl' => 'Amz HL Correctly Utilized',
                                    'amazon.kw.cpc.zero.list' => 'KW CPC Zero',
                                    'amazon.pt.cpc.zero.list' => 'PT CPC Zero',
                                ]],
                                'EbayAds' => ['eBay Ads', [
                                    'ebay.campaign.ads' => 'eBay Campaign Ads (Raw)',
                                    'ebay.kw.promoted' => 'eBay KW Promoted',
                                    'ebay.promoted.stores' => 'eBay Promoted Stores (Raw)',
                                    'ebay.ads.missing' => 'eBay Missing Ads',
                                    'ebay2.campaign.ads' => 'eBay 2 Campaign Ads (Raw)',
                                    'ebay2.kw.promoted' => 'eBay 2 KW Promoted',
                                    'ebay2.ads.missing' => 'eBay 2 Missing Ads',
                                    'ebay3.campaign.ads' => 'eBay 3 Campaign Ads (Raw)',
                                    'ebay3.ads.missing' => 'eBay 3 Missing Ads',
                                ]],
                                'GoogleAds' => ['Google Ads', [
                                    'google.shopping.campaigns' => 'Google Shopping',
                                    'google.shopping.ads.missing' => 'Google Shopping Missing Ads',
                                    'google.shopping.campaigns.revised' => 'Revised (Neg KW)',
                                    'google.serp.campaigns' => 'Google SERP Campaigns',
                                    'google.serp.ads.missing' => 'Google SERP Missing Ads',
                                    'google.serp.audit' => 'Google SERP Audit',
                                    'google.youtube.ads.campaigns' => 'YouTube Ads',
                                    'google.youtube.ads.missing' => 'YouTube Missing Ads',
                                    'google.youtube.ads.audit' => 'YouTube Ads Audit',
                                ]],
                                'MetaAds' => ['Facebook / Meta Ads', [
                                    'facebook.all.ads.sheet' => 'Meta Ads All',
                                    'facebook.ads.audit' => 'Facebook Ads Audit',
                                    'meta.ads.manager.dashboard' => 'Meta Ads Manager',
                                    'meta.ads.saved.raw' => 'All Raw Meta Ads',
                                    'facebook.ads.channel' => 'Facebook Ads (All)',
                                    'instagram.ads.channel' => 'Instagram Ads (All)',
                                    'facebook.video.ads.sheet' => 'Facebook Video Ads Sheet',
                                    'facebook.carousal.ads.sheet' => 'Facebook Carousal Ads Sheet',
                                    'music.store.ads.sheet' => 'Music Store',
                                    'music.school.ads.sheet' => 'Music School',
                                    'facebook.ads.master' => 'Facebook Ads (Video)',
                                    'facebook.feed.ads.master' => 'Facebook In Feed',
                                    'facebook.reel.ads.master' => 'Facebook Reel Ads',
                                    'instagram.ads.master' => 'Instagram Ads',
                                    'instagram.feed.ads.master' => 'Instagram In Feed',
                                    'instagram.reel.ads.master' => 'Instagram Reel Ads',
                                ]],
                                'TiktokAds' => ['TikTok / Video Ads', [
                                    'tiktokshop.ads' => 'TikTok Shop Ads',
                                    'tiktok.gmv.ads.raw' => 'GMV Tiktok Ads Raw Data',
                                    'tiktok2.gmv.ads.raw' => 'GMV Tiktok 2 Ads Raw Data',
                                    'tiktok2.gmv.max.campaigns' => 'GMV Max Campaigns (TikTok 2)',
                                    'tiktok.gmv.max.campaigns' => 'GMV Max Campaigns',
                                    'tiktok.video.quality' => 'TikTok Video Quality',
                                    'tiktok.video.ads' => 'TikTok Video Ads',
                                    'tiktok.ads.master' => 'Tik Tok Video Ads (Master)',
                                    'youtube.video.ads' => 'YouTube Video Ads',
                                    'youtube.ads.master' => 'YouTube Ads',
                                    'youtube.shorts.ads.master' => 'YouTube Shorts Ads',
                                    'video.ads.master' => 'Video Ads Master',
                                ]],
                                'MissingAds' => ['Missing Ads (Other Channels)', [
                                    'tiktok.ads.missing' => 'TikTok Missing Ads',
                                    'tiktok1.ads.missing' => 'TikTok 1 Missing Ads',
                                    'tiktok2.ads.missing' => 'TikTok 2 Missing Ads',
                                    'temu.ads.missing' => 'Temu Missing Ads',
                                    'temu2.ads.missing' => 'Temu 2 Missing Ads',
                                    'walmart.missing.ads' => 'Walmart Missing Ads',
                                    'channel.ads.missing|temu3' => 'Temu 3 Missing Ads',
                                    'channel.ads.missing|macys' => 'Macys Missing Ads',
                                    'channel.ads.missing|depop' => 'Depop Missing Ads',
                                    'channel.ads.missing|vinted' => 'Vinted Missing Ads',
                                    'channel.ads.missing|purchasingpower' => 'Purchasing Power Missing Ads',
                                    'channel.ads.missing|wayfair' => 'Wayfair Missing Ads',
                                    'channel.ads.missing|reverb' => 'Reverb Missing Ads',
                                    'channel.ads.missing|topdawg' => 'TopDawg Missing Ads',
                                    'channel.ads.missing|doba' => 'Doba Missing Ads',
                                    'channel.ads.missing|aliexpress' => 'AliExpress Missing Ads',
                                    'channel.ads.missing|alibaba' => 'Alibaba Missing Ads',
                                    'channel.ads.missing|faire' => 'Faire Missing Ads',
                                    'channel.ads.missing|mercariwship' => 'Mercari W Ship Missing Ads',
                                    'channel.ads.missing|mercariwoship' => 'Mercari WO Ship Missing Ads',
                                    'channel.ads.missing|fbmarketplace' => 'FB Marketplace Missing Ads',
                                    'channel.ads.missing|fbshop' => 'FB Shop Missing Ads',
                                    'channel.ads.missing|instagramshop' => 'Instagram Shop Missing Ads',
                                    'channel.ads.missing|pls' => 'PLS Missing Ads',
                                    'channel.ads.missing|shein' => 'Shein Missing Ads',
                                    'channel.ads.missing|bestbuy' => 'Best Buy Missing Ads',
                                    'channel.ads.missing|newegg' => 'Newegg Missing Ads',
                                ]],
                            ];
                        @endphp
                        @php
                            // "Missing ads" counts (each is cached ~5 min by its own controller). A failure never breaks the menu.
                            $adsMissingCountSources = [
                                'amazon.ads.missing' => fn () => \App\Http\Controllers\AmazonAdsMissingController::missingTotalCount(),
                                'ebay.ads.missing' => fn () => \App\Http\Controllers\Campaigns\EbayMissingAdsController::missingTotalCount(),
                                'ebay2.ads.missing' => fn () => \App\Http\Controllers\Campaigns\Ebay2MissingAdsController::missingTotalCount(),
                                'ebay3.ads.missing' => fn () => \App\Http\Controllers\Campaigns\Ebay3MissingAdsController::missingTotalCount(),
                                'temu.ads.missing' => fn () => \App\Http\Controllers\Campaigns\Temu1MissingAdsController::missingTotalCount(),
                                'temu2.ads.missing' => fn () => \App\Http\Controllers\Campaigns\Temu2MissingAdsController::missingTotalCount(),
                                'walmart.missing.ads' => fn () => \App\Http\Controllers\Campaigns\WalmartMissingAdsController::missingTotalCount(),
                                'google.shopping.ads.missing' => fn () => \App\Http\Controllers\Campaigns\GoogleShoppingAdsMissingController::missingTotalCount(),
                                'google.serp.ads.missing' => fn () => \App\Http\Controllers\Campaigns\GoogleSerpAdsMissingController::missingTotalCount(),
                                'google.youtube.ads.missing' => fn () => \App\Http\Controllers\Campaigns\GoogleYoutubeAdsMissingController::missingTotalCount(),
                                'tiktok.ads.missing' => fn () => \App\Http\Controllers\Campaigns\TiktokAdsMissingController::missingTotalCount(),
                                'tiktok1.ads.missing' => fn () => \App\Http\Controllers\Campaigns\Tiktok1MissingAdsController::missingTotalCount(),
                                'tiktok2.ads.missing' => fn () => \App\Http\Controllers\Campaigns\Tiktok2MissingAdsController::missingTotalCount(),
                            ];
                            $adsChannelMissingCounts = null;
                        @endphp
                        @foreach ($adsMasterGroups as $adsGroupKey => [$adsGroupLabel, $adsGroupLinks])
                            @php
                                $adsGroupItems = [];
                                $adsGroupTotal = 0;
                                foreach ($adsGroupLinks as $adsRouteKey => $adsLabel) {
                                    [$adsRoute, $adsParam] = array_pad(explode('|', $adsRouteKey, 2), 2, null);
                                    if (! Route::has($adsRoute)) {
                                        continue;
                                    }
                                    $adsCount = null;
                                    try {
                                        if ($adsParam && $adsRoute === 'channel.ads.missing') {
                                            // cache only (kept warm by ads:warm-missing-counts) - never computed during a page load
                                            $adsChannelMissingCounts ??= (array) \Illuminate\Support\Facades\Cache::get('channel_listing_missing_ads_counts', []);
                                            $adsCount = $adsChannelMissingCounts[$adsParam] ?? null;
                                        } elseif (isset($adsMissingCountSources[$adsRoute])) {
                                            $adsCount = $adsMissingCountSources[$adsRoute]();
                                        }
                                    } catch (\Throwable $e) {
                                        $adsCount = null;
                                    }
                                    $adsCount = $adsCount === null ? null : (int) $adsCount;
                                    $adsGroupTotal += (int) $adsCount;
                                    $adsGroupItems[] = [
                                        'url' => $adsParam ? route($adsRoute, ['channel' => $adsParam]) : route($adsRoute),
                                        'label' => $adsLabel,
                                        'count' => $adsCount,
                                    ];
                                }
                            @endphp
                            <li class="side-nav-item">
                                <a data-bs-toggle="collapse" href="#sidebarAdsMaster{{ $adsGroupKey }}" aria-expanded="false"
                                    aria-controls="sidebarAdsMaster{{ $adsGroupKey }}">
                                    <span>{{ $adsGroupLabel }}</span>
                                    @if ($adsGroupTotal > 0)
                                        <span class="badge bg-danger rounded-pill" title="Total missing ads in this group">{{ number_format($adsGroupTotal) }}</span>
                                    @endif
                                    <span class="menu-arrow"></span>
                                </a>
                                <div class="collapse" id="sidebarAdsMaster{{ $adsGroupKey }}">
                                    <ul class="side-nav-third-level">
                                        @foreach ($adsGroupItems as $adsItem)
                                            <li>
                                                <a href="{{ $adsItem['url'] }}">{{ $adsItem['label'] }}
                                                    @if (($adsItem['count'] ?? 0) > 0)
                                                        <span class="badge bg-danger rounded-pill">{{ number_format($adsItem['count']) }}</span>
                                                    @endif
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarPages2" aria-expanded="false"
                    aria-controls="sidebarPages2" class="side-nav-link">
                    <i class="ri-store-3-line"></i>
                    <span>Marketing Masters</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarPages2">
                    <ul class="side-nav-second-level">

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarvideoSales" aria-expanded="false"
                                aria-controls="sidebarvideoSales">
                                <span>VD Video Directory</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarvideoSales">
                                <ul class="side-nav-third-level">
                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#videoSalesSubmenu" aria-expanded="false"
                                            aria-controls="videoSalesSubmenu">
                                            <span>VD Product Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="videoSalesSubmenu">
                                            <ul class="side-nav-third-level">
                                                <li>
                                                    <a href="{{ route('mm.video.posted') }}">VD Product Videos</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('mm.product.video.upload') }}">VD Product Video
                                                        Upload</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>
                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#videoSalesSubmenu2" aria-expanded="false"
                                            aria-controls="videoSalesSubmenu2">
                                            <span>VD Assembly Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="videoSalesSubmenu2">
                                            <ul class="side-nav-third-level">
                                                <li>
                                                    <a href="{{ route('mm.assembly.video.posted') }}">VD Assembly
                                                        Video</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('mm.assembly.video.upload') }}">VD Assembly
                                                        Video Upload</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>
                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#videoSalesSubmenu3" aria-expanded="false"
                                            aria-controls="videoSalesSubmenu3">
                                            <span>VD 3D Video Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="videoSalesSubmenu3">
                                            <ul class="side-nav-third-level">
                                                <li>
                                                    <a href="{{ route('mm.3d.video.posted') }}">VD 3D Video</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('mm.3d.video.upload') }}">VD 3D Video
                                                        Upload</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>

                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#videoSalesSubmenu4" aria-expanded="false"
                                            aria-controls="videoSalesSubmenu4">
                                            <span>VD 360 Video Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="videoSalesSubmenu4">
                                            <ul class="side-nav-third-level">
                                                <li>
                                                    <a href="{{ route('mm.360.video.posted') }}">VD 360 Video</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('mm.360.video.upload') }}">VD 360 Video
                                                        Upload</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>


                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#videoSalesSubmenu5" aria-expanded="false"
                                            aria-controls="videoSalesSubmenu5">
                                            <span>VD Benefits Video Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="videoSalesSubmenu5">
                                            <ul class="side-nav-third-level">
                                                <li>
                                                    <a href="{{ route('mm.benefits.video.posted') }}">VD Benefits
                                                        Video</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('mm.benefits.video.upload') }}">VD Benefits
                                                        Video Upload</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>
                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#videoSalesSubmenu6" aria-expanded="false"
                                            aria-controls="videoSalesSubmenu6">
                                            <span>VD DIY Video Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="videoSalesSubmenu6">
                                            <ul class="side-nav-third-level">
                                                <li>
                                                    <a href="{{ route('mm.diy.video.posted') }}">VD DIY Video</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('mm.diy.video.upload') }}">VD DIY Video
                                                        Upload</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>
                                    <li class="side-nav-item">
                                        <a data-bs-toggle="collapse" href="#shoppable" aria-expanded="false"
                                            aria-controls="shoppable">
                                            <span>VD Shoppable Video Group</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="shoppable">
                                            <ul class="side-nav-third-level">
                                                {{-- <li>
                                                    <a href="{{ route('one.ration') }}">VD 1:1 RATIO</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('four.ration') }}">VD 4:5 RATIO</a>
                                                </li> --}}
                                                <li>
                                                    <a href="{{ route('nine.ration') }}">VD 9:16 RATIO</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('sixteen.ration') }}">VD 16:9 RATIO</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#video-ads-master" aria-expanded="false"
                                aria-controls="video-ads-master" class="side-nav-link">
                                <span>Video Request & Check</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="video-ads-master">
                                <ul class="side-nav-second-level">
                                    <li>
                                        <a href="{{ route('facebook.ads.master') }}">Facebook Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('facebook.feed.ads.master') }}">Facebook In Feed</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('facebook.reel.ads.master') }}">Facebook Reel Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.ads.master') }}">Instagram Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.feed.ads.master') }}">Instagram In Feed</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('instagram.reel.ads.master') }}">Instagram Reel Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('youtube.ads.master') }}">YouTube Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('youtube.shorts.ads.master') }}">YouTube Shorts Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('tiktok.ads.master') }}">Tik Tok Video Ads</a>
                                    </li>
                                </ul>
                            </div>
                        </li>


                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#meta-ads-master" aria-expanded="false"
                                aria-controls="meta-ads-master" class="side-nav-link">
                                <span>Meta Ads Manager</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="meta-ads-master">
                                <ul class="side-nav-second-level">
                                    <li>
                                        <a href="{{ route('meta.ads.manager.dashboard') }}">Meta Ads</a>
                                    </li>
                                    @if (Route::has('meta.ads.saved.raw'))
                                    <li>
                                        <a href="{{ route('meta.ads.saved.raw') }}">All Raw Meta Ads</a>
                                    </li>
                                    @endif
                                </ul>
                            </div>
                        </li>

                        <li>
                            <a data-bs-toggle="collapse" href="#lqsSubmenu" aria-expanded="false"
                                aria-controls="lqsSubmenu">
                                <span>LQS</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="lqsSubmenu">
                                <ul class="side-nav-fourth-level">
                                    <li>
                                        <a href="{{ route('lqs.master.view') }}">LQS Master</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('lqs.amz.view') }}">LQS Amz</a>
                                    </li>
                                    @foreach(\App\Support\Lqs\LqsMarketplaceCatalog::all() as $lqsSlug => $lqsChannel)
                                    <li>
                                        <a href="{{ route('lqs.'.$lqsSlug.'.view') }}">{{ $lqsChannel['title'] }}</a>
                                    </li>
                                    @endforeach
                                </ul>
                            </div>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarLayouts" aria-expanded="false"
                    aria-controls="sidebarLayouts" class="side-nav-link">
                    <i class="ri-store-line"></i> <!-- Marketplace icon -->
                    <span class="menu-arrow"></span>
                    <span>Marketplace </span>
                </a>
                <div class="collapse" id="sidebarLayouts">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('marketplace.percentage') }}">Marketplace %</a>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarSecondLevel" aria-expanded="false"
                                aria-controls="sidebarSecondLevel">
                                <span> Amz FBM </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarSecondLevel">
                                <ul class="side-nav-third-level">

                                    {{-- Amazon FBA submenu --}}



                                    <li>
                                        <a href="{{ route('listing.amazon') }}">Listing Amz</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.item.data') }}">Amz Data</a>
                                    </li>
                                    <li>

                                        <a href="{{ url('/amazon-tabulator-view') }}">Analytics Amz
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('serp.api.amz.raw.data') }}">Raw Data SERP API AMZ</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.zero.views.diagnostic') }}">Amazon 0 Views Diagnostic</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.buybox') }}">Amz Buybox</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.reviews') }}">Amz Reviews</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.returns') }}">AMZ Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.cvr.issues') }}">Amz CVR Issues</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.titles') }}">Amz Titles</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('amz.listing.variation.verify') }}" class="amz-lvv-mismatch-nav">
                                            Amz Listing Variation Verify
                                            @php $amzLvvMismatchCount = \App\Http\Controllers\MarketPlace\AmzListingVariationVerifyController::mismatchCountForSidebar(); @endphp
                                            @if($amzLvvMismatchCount > 0)
                                                <span class="badge bg-danger rounded-pill">{{ $amzLvvMismatchCount }}</span>
                                            @endif
                                        </a>
                                    </li>
                                    <li>

                                        <a href="{{ url('/amazonpricing-cvr-tabular') }}">FBM SEO Amz
                                        </a>
                                    </li>


                                    {{-- <li>
                                        <a href="{{ route('amazon.ad-running.list') }}">Amz FBM Ad Running</a>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('amazon.campaign.reports') }}">Amz Ads Report</a>
                                    </li> --}}
                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#amazonAdsReport" aria-expanded="false"
                                            aria-controls="amazonAdsReport">
                                            <span>Amz FBM Ads Report</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="amazonAdsReport">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('amazon.kw.ads') }}">Amz FBM KW Ads</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.pt.ads') }}">Amz FBM PT Ads</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.hl.ads') }}">Amz FBM HL Ads</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#amazonACOS" aria-expanded="false"
                                            aria-controls="amazonACOS">
                                            <span>Amz FBM ACOS Control</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="amazonACOS">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('amazon.acos.kw.control') }}">Amz FBM ACOS
                                                        KW</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.acos.pt.control') }}">Amz FBM ACOS
                                                        PT</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#amazonPinkDilAds" aria-expanded="false"
                                            aria-controls="amazonPinkDilAds">
                                            <span>Amz FBM Pink Dil Ads</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="amazonPinkDilAds">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('amazon.pink.dil.kw.ads') }}">Amz FBM Pink
                                                        KW</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.pink.dil.pt.ads') }}">Amz FBM Pink
                                                        PT</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    <li>
                                        <a data-bs-toggle="collapse" href="#amazonBudget" aria-expanded="false"
                                            aria-controls="amazonBudget">
                                            <span>FBM AD Amz</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="amazonBudget">
                                            <ul class="side-nav-forth-level amz-fbm-ad-submenu">
                                                <li>
                                                    <a href="{{ route('amazon.ads.all') }}">Ads All Amz</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.ads.fbm-targeting') }}">Keyword Targeting</a>
                                                </li>
                                                @if (Route::has('amazon.ads.campaign-link.index'))
                                                <li>
                                                    <a href="{{ route('amazon.ads.campaign-link.index') }}">Campaign Link Amz</a>
                                                </li>
                                                @endif
                                                @if (Route::has('amazon.ads.negative-link.index'))
                                                <li>
                                                    <a href="{{ route('amazon.ads.negative-link.index') }}">Negative Link Amz</a>
                                                </li>
                                                @endif
                                                <li>
                                                    <a href="{{ route('amazon.ads.audit') }}">Ads Audit Amz</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.ads.missing') }}" class="amz-ads-missing-nav">
                                                        Ads Missing Amz
                                                        @php $amzAdsMissingCount = \App\Http\Controllers\AmazonAdsMissingController::missingTotalCount(); @endphp
                                                        @if($amzAdsMissingCount > 0)
                                                            <span class="badge bg-danger rounded-pill">{{ $amzAdsMissingCount }}</span>
                                                        @endif
                                                    </a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.ads.categories') }}">Ads Categories Amz</a>
                                                </li>
                                                {{-- <li>
                                                    <a href=" {{ route('amazon-sp.amz-utilized-bgt-kw') }} "> >
                                                        UTILIZED BGT KW</a>
                                                </li>
                                                <li>
                                                    <a href=" {{ route('amazon-sb.amz-utilized-bgt-hl') }} "> >
                                                        UTILIZED BGT HL</a>
                                                </li>
                                                <li>
                                                    <a href=" {{ route('amazon-sp.amz-utilized-bgt-pt') }} "> >
                                                        UTILIZED BGT PT</a>
                                                </li>
                                                <li>
                                                    <a href=" {{ route('amazon-sp.amz-under-utilized-bgt-kw') }} ">
                                                        UNDER-UTILIZED BGT KW</a>
                                                </li>
                                                <li>
                                                    <a href=" {{ route('amazon-sb.amz-under-utilized-bgt-hl') }} ">
                                                        UNDER-UTILIZED BGT HL</a>
                                                </li>
                                                <li>
                                                    <a href=" {{ route('amazon-sp.amz-under-utilized-bgt-pt') }} ">
                                                        UNDER-UTILIZED BGT PT</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.amz-correctly-utilized-bgt-kw') }}">CORRECTLY
                                                        UTILIZED KW</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.amz-correctly-utilized-bgt-hl') }}">CORRECTLY
                                                        UTILIZED HL</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.amz-correctly-utilized-bgt-pt') }}">CORRECTLY
                                                        UTILIZED PT</a>
                                                </li> --}}
                                            </ul>
                                        </div>
                                    </li>
                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#amazonCpc" aria-expanded="false"
                                            aria-controls="amazonCpc">
                                            <span>Amz FBM CPC 0</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="amazonCpc">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('amazon.kw.cpc.zero.list') }}">KW CPC ZERO</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.pt.cpc.zero.list') }}">PT CPC ZERO</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#amazonFbaACOS" aria-expanded="false"
                                            aria-controls="amazonFbaACOS">
                                            <span>Amz FBA ACOS</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="amazonFbaACOS">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('amazon.fba.acos.kw.control') }}">KW
                                                        Control</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('amazon.fba.acos.pt.control') }}">PT
                                                        Control</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    {{-- Add EXtra For Amazon Pricing --}}
                                </ul>
                            </div>
                        </li>


                        {{-- <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarFBAcvr" aria-expanded="false"
                                aria-controls="sidebarFBAcvr">
                                <span>AMZ FBA</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarFBAcvr">
                                <ul class="">
                                    <li>
                                        <a href="{{ url('fba-analytics-page') }}">AMZ Sales</a>
                                    </li>
                                </ul>
                            </div>
                        </li> --}}

                        {{-- Amazon Competitors--}}
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarThirdLevel" aria-expanded="false"
                                aria-controls="sidebarThirdLevel">
                                <span> eBay </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarThirdLevel">
                                <ul class="side-nav-third-level">

                                    <li>
                                        <a href="{{ route('listing.ebay') }}">Listing EBay</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay1.data') }}">Ebay1 Data</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('category.specifics') }}">Category Specifics</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay.listing.errors') }}">Ebay Listing Errors</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay2.item.data') }}">Ebay2 Data</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay3.item.data') }}">Ebay3 Data</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay.listing.variation.verify') }}">Ebay Listing Variation Verify</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay.returns') }}">Ebay - Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('ebay-tabulator-view') }}">Ebay - Analytics
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay.volume-pricing') }}">Volume Pricing discount</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay.bundle-discount') }}">Ebay 1 Bundle Discount</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('volume.pricing') }}">Volume Pricing Tabulator</a>
                                    </li>

                                    {{-- <li>
                                        <a href="{{ url('ebay-pricing-data') }}">Ebay Pricing Data</a>
                                    </li> --}}

                                    {{-- <li>
                                        <a href="{{ url('ebay-pricing-increase') }}">Ebay Pricing
                                            Increase </a>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('ebay.views.data') }}">Ebay Views</a>
                                    </li> --}}
                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#ebayAcosSubmenu" aria-expanded="false"
                                            aria-controls="ebayAcosSubmenu">
                                            <span>Ebay ACOS Control</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="ebayAcosSubmenu">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('ebay-over-uti-acos-pink') }}">EBAY > ACOS
                                                        PINK</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay-over-uti-acos-green') }}">EBAY > ACOS
                                                        GREEN</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay-over-uti-acos-red') }}">EBAY > ACOS
                                                        RED</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay-under-uti-acos-pink') }}">EBAY < ACOS
                                                            PINK</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay-under-uti-acos-green') }}">EBAY < ACOS
                                                            GREEN</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay-under-uti-acos-red') }}">EBAY < ACOS
                                                            RED</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('ebay.pink.dil.ads') }}">Ebay Pink Dil Ads</a>
                                    </li> --}}
                                    <li>
                                        <a href="{{ route('ebay.campaign.ads') }}">eBay Campaign Ads (Raw)</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay.kw.promoted') }}">eBay KW Promoted</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay.promoted.stores') }}">eBay Promoted Stores (Raw)</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay.ads.missing') }}">eBay Missing Ads
                                            @php $ebayAdsMissingCount = \App\Http\Controllers\Campaigns\EbayMissingAdsController::missingTotalCount(); @endphp
                                            @if($ebayAdsMissingCount > 0)
                                                <span class="badge bg-danger rounded-pill">{{ number_format($ebayAdsMissingCount) }}</span>
                                            @endif
                                        </a>
                                    </li>
                                    {{-- <li>
                                        <a href="{{ route('ebay.running.ads') }}">Ebay Running Ads</a>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('ebay-over-uti') }}">Ebay OVER UTIL.</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay-under-utilize') }}">Ebay UNDER UTIL.</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay-correctly-utilize') }}">Ebay CORRECTLY UTIL.</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay.keywords.ads.less-than-twenty') }}">Ebay Ads <
                                                $30</a>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('ebay-make-new-campaign-kw') }}">Ebay MAKE CAMP. KW</a>
                                    </li> --}}
                                </ul>
                            </div>
                        </li>



                        {{-- Shopify --}}
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarshopifyb2c" aria-expanded="false"
                                aria-controls="sidebarshopifyb2c">
                                <span> Shopify B2C </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarshopifyb2c">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('shopifyb2c.item.data') }}">Shopify Main Data</a></li>

                                    <li>
                                        <a href="{{ route('listing.shopifyb2c') }}">Listing Shopify B2C</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('shopify.b2c.listing.variation.verify') }}">Shopify B2C Listing Variation Verify</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('shopifyb2c.returns') }}">Shopify B2C Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/shopify-b2c-pricing') }}">
                                            Shopify B2C - Analytics</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('shopify.openbox.analytics') }}">Shopify Open Box</a>
                                    </li>


                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarshopifyb2b" aria-expanded="false"
                                aria-controls="sidebarshopifyb2b">
                                <span> Shopify B2B </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarshopifyb2b">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('shopifywholesale.item.data') }}">Shopify B2B Data</a></li>
                                    <li>
                                        <a href="{{ url('/shopify-b2b-pricing') }}">
                                            Business Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('business5core.volume-pricing') }}">Volume Pricing</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('business5core.coupons') }}">Coupons</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('shopify.b2b.listing.variation.verify') }}">Shopify B2B Listing Variation Verify</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarmacy" aria-expanded="false"
                                aria-controls="sidebarmacy">
                                <span> Macy's </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarmacy">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('macys.item.data') }}">Macy's Data</a></li>

                                    <li>
                                        <a href="{{ route('listing.macys') }}">Listing Macy's</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('macys.listing.variation.verify') }}">Macys Listing Variation Verify</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('macy.returns') }}">Macys Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/macys-pricing') }}">Macys - Analytics</a>
                                    </li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'macys']) }}">Missing Ads</a></li>

                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarDepop" aria-expanded="false"
                                aria-controls="sidebarDepop">
                                <span> Depop </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarDepop">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('depop.item.data') }}">Depop Data</a></li>
                                    <li>
                                        @php $depopMissingLCount = \App\Support\Marketplace\ListingChannelCounts::missingLInvForSidebar('depop'); @endphp
                                        <a href="{{ route('listing.depop') }}">Listing Depop
                                            @if($depopMissingLCount > 0)
                                                <span class="badge bg-danger text-white rounded-pill ms-1" title="Missing L > 0">{{ number_format($depopMissingLCount) }}</span>
                                            @endif
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('depop.pricing') }}">Depop - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('depop.sheet') }}">Depop Sales Data</a>
                                    </li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'depop']) }}">Missing Ads</a></li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarVinted" aria-expanded="false"
                                aria-controls="sidebarVinted">
                                <span> Vinted </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarVinted">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('vinted.item.data') }}">Vinted Data</a></li>
                                    <li>
                                        <a href="{{ route('vinted.analytics') }}">Vinted - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('vinted.sheet') }}">Vinted Sales Data</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('vinted.main.images') }}">Vinted Main Image</a>
                                    </li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'vinted']) }}">Missing Ads</a></li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarPurchasingPower" aria-expanded="false"
                                aria-controls="sidebarPurchasingPower">
                                <span> Purchasing Power </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarPurchasingPower">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('purchasingpower.item.data') }}">Purchasing Power Data</a></li>
                                    <li>
                                        <a href="{{ route('purchasingpower.returns') }}">Purchasing Power Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/purchasing-power-pricing') }}">Purchasing Power - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('/purchasing-power-sales') }}">Purchasing Power Sales</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('purchasing.power.listing.variation.verify') }}">Purchasing Power Listing Variation Verify</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('channel.ads.missing', ['channel' => 'purchasingpower']) }}">Missing Ads</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarwayfair" aria-expanded="false"
                                aria-controls="sidebarwayfair">
                                <span> Wayfair </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarwayfair">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('wayfair.item.data') }}">Wayfair Data</a></li>
                                   
                                    <li>
                                        <a href="{{ route('wayfair.pricing.view') }}">Wayfair - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('listing.wayfair') }}">Listing Wayfair</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('wayfair.variation.verify') }}">Wayfair Variation Verify</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('channel.ads.missing', ['channel' => 'wayfair']) }}">Missing Ads</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarReverb" aria-expanded="false"
                                aria-controls="sidebarReverb">
                                <span> Reverb </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarReverb">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('reverb.item.data') }}">Reverb Data</a></li>
                                    <li>
                                        <a href="{{ route('reverb.returns') }}">Reverb Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('reverb-pricing') }}">Reverb - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('reverb-sales') }}">Reverb Sales Data</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('reverb-bump') }}">Reverb Bump (Raw API)</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('listing.reverb') }}">Listing Reverb</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('channel.ads.missing', ['channel' => 'reverb']) }}">Missing Ads</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarTopDawg" aria-expanded="false"
                                aria-controls="sidebarTopDawg">
                                <span> TopDawg </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarTopDawg">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('topdawg.item.data') }}">TopDawg Data</a></li>
                                    <li>
                                        <a href="{{ route('topdawg.pricing') }}">TopDawg - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('topdawg.sales.dashboard') }}">TopDawg Sales Data</a>
                                    </li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'topdawg']) }}">Missing Ads</a></li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarTemu" aria-expanded="false"
                                aria-controls="sidebarTemu">
                                <span> Temu </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarTemu">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('listing.temu') }}">Listing Temu 1</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu.returns') }}">Temu 1 Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('newtemuone.index') }}">Temu 1 Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu.action.alerts') }}">Temu Actionalerts</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu.traffic.boost') }}">Temu Traffic Boost</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu1.raw.data') }}">Temu 1 Raw Data</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu1.item.data') }}">Temu 1 Data</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu.ads') }}">Temu Ads (API)</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu.ads.missing') }}" class="temu-ads-missing-nav">
                                            Temu 1 Missing Ads
                                            @php $temu1AdsMissingCount = \App\Http\Controllers\Campaigns\Temu1MissingAdsController::missingTotalCount(); @endphp
                                            @if($temu1AdsMissingCount > 0)
                                                <span class="badge bg-danger rounded-pill">{{ number_format($temu1AdsMissingCount) }}</span>
                                            @endif
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('map.issues.channel', ['channel' => 'temu']) }}">Missing Mapping Temu</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarTemu2Analytics" aria-expanded="false"
                                aria-controls="sidebarTemu2Analytics">
                                <span> Temu 2 </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarTemu2Analytics">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('listing.temu2') }}">Listing Temu 2</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu2.returns') }}">Temu 2 Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('newtemutwo.index') }}">Temu 2 Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu2.item.data') }}">Temu 2 Data</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu2.ads') }}">Temu 2 Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu2.ads.missing') }}" class="temu2-ads-missing-nav">
                                            Temu 2 Missing Ads
                                            @php $temu2AdsMissingCount = \App\Http\Controllers\Campaigns\Temu2MissingAdsController::missingTotalCount(); @endphp
                                            @if($temu2AdsMissingCount > 0)
                                                <span class="badge bg-danger rounded-pill">{{ number_format($temu2AdsMissingCount) }}</span>
                                            @endif
                                        </a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu2.variation.verify') }}">Temu 2 Ads Variation Verification</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu2.listing.variation.verify') }}">Temu 2 Listing Variation Verify</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarTemu3Analytics" aria-expanded="false"
                                aria-controls="sidebarTemu3Analytics">
                                <span> Temu 3 </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarTemu3Analytics">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('temu3.returns') }}">Temu 3 Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu3.decrease') }}">Temu 3 - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu3.tabulator') }}">Temu 3 Sales Data</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('temu3.item.data') }}">Temu 3 Data</a>
                                    </li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'temu3']) }}">Missing Ads</a></li>
                                </ul>
                            </div>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarThirdLevel1" aria-expanded="false"
                                aria-controls="sidebarThirdLevel">
                                <span> Doba </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarThirdLevel1">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('doba.item.data') }}">Doba Data</a></li>

                                    <li>
                                        <a href="{{ url('doba-tabulator') }}">Doba Analytics Paid</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('doba.withoutship') }}">Doba Analytics Pre-Paid</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('listing.doba') }}">Listing Doba</a>
                                    </li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'doba']) }}">Missing Ads</a></li>





                                </ul>
                            </div>
                        </li>

                        <!-- Ebay 2 -->
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarEbay2" aria-expanded="false"
                                aria-controls="sidebarEbay2">
                                <span> Ebay 2 </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarEbay2">
                                <ul class="side-nav-third-level">
                                    <li> <a href="{{ route('ebay2.returns') }}">Ebay 2 - Returns</a>
                                    </li>
                                    <li> <a href="{{ url('ebay2-tabulator-view') }}">Ebay 2 - Analytics</a>
                                    </li>
                                    <li> <a href="{{ url('ebay2op-tabulator-view') }}">Ebay 2 Open Box </a>
                                    </li>

                                    <li>
                                        <a href="{{ route('listing.ebayTwo') }}">Listing Ebay 2</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay2.listing.variation.verify') }}">Ebay 2 Listing Variation Verify</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay2.variation.type') }}">Ebay 2 Variation Type</a>
                                    </li>

                                    <li>
                                        <a href="{{ route('ebay2.campaign.ads') }}">eBay 2 Campaign Ads (Raw)</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay2.kw.promoted') }}">eBay 2 KW Promoted</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay2.ads.missing') }}">eBay 2 Missing Ads
                                            @php $ebay2AdsMissingCount = \App\Http\Controllers\Campaigns\Ebay2MissingAdsController::missingTotalCount(); @endphp
                                            @if($ebay2AdsMissingCount > 0)
                                                <span class="badge bg-danger rounded-pill">{{ number_format($ebay2AdsMissingCount) }}</span>
                                            @endif
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <!-- Ebay 3 -->
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarEbay3" aria-expanded="false"
                                aria-controls="sidebarEbay3">
                                <span> Ebay 3 </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarEbay3">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('ebay3.returns') }}">Ebay 3 - Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ url('ebay3-tabulator-view') }}">Ebay 3 - Analytics</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('listing.ebayThree') }}">Listing Ebay 3</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.listing.variation.verify') }}">Ebay 3 Listing Variation Verify</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.variation.type') }}">Ebay 3 Variation Type</a>
                                    </li>


                                    {{-- <li>
                                        <a data-bs-toggle="collapse" href="#ebay3AcosSubmenu"
                                            aria-expanded="false" aria-controls="ebay3AcosSubmenu">
                                            <span>Ebay 3 ACOS Control</span>
                                            <span class="menu-arrow"></span>
                                        </a>
                                        <div class="collapse" id="ebay3AcosSubmenu">
                                            <ul class="side-nav-fourth-level">
                                                <li>
                                                    <a href="{{ route('ebay3-over-uti-acos-pink') }}">Over ACOS
                                                        PINK</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay3-over-uti-acos-green') }}">Over ACOS
                                                        GREEN</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay3-over-uti-acos-red') }}">Over ACOS
                                                        RED</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay3-under-uti-acos-pink') }}">Under ACOS
                                                        PINK</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay3-under-uti-acos-green') }}">Under ACOS
                                                        GREEN</a>
                                                </li>
                                                <li>
                                                    <a href="{{ route('ebay3-under-uti-acos-red') }}">Under ACOS
                                                        RED</a>
                                                </li>
                                            </ul>
                                        </div>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('ebay3.pink.dil.ads') }}">Ebay 3 Pink Dil Ads</a>
                                    </li> --}}
                                    {{-- <li>
                                        <a href="{{ route('ebay3.over.utilized') }}">Ebay 3 OVER UTIL.</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.under.utilized') }}">Ebay 3 UNDER UTIL.</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.correctly.utilized') }}">Ebay 3 CORRECTLY UTIL.</a>
                                    </li> --}}
                                    <li>
                                        <a href="{{ route('ebay3.campaign.ads') }}">eBay 3 Campaign Ads (Raw)</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.ads.missing') }}">eBay 3 Missing Ads
                                            @php $ebay3AdsMissingCount = \App\Http\Controllers\Campaigns\Ebay3MissingAdsController::missingTotalCount(); @endphp
                                            @if($ebay3AdsMissingCount > 0)
                                                <span class="badge bg-danger rounded-pill">{{ number_format($ebay3AdsMissingCount) }}</span>
                                            @endif
                                        </a>
                                    </li>
                                    {{-- <li>
                                        <a href="{{ route('ebay3.keywords.ads') }}">Ebay 3 Keywords Ads</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.keywords.ads.less-than-thirty') }}">Ebay 3 Ads <
                                                $30</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('ebay3.running.ads') }}">Ebay 3 Running Ads</a>
                                    </li> --}}
                                </ul>
                            </div>
                        </li>


                        <!-- Walmart -->
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarWalmart" aria-expanded="false"
                                aria-controls="sidebarWalmart">
                                <span> Walmart </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarWalmart">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('walmart.item.data') }}">Walmart Data</a></li>
                                    <li>
                                        <a href="{{ route('walmart.returns') }}">Walmart Returns</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('walmart.sheet.upload') }}">Walmart - Analytics</a>
                                    </li>

                        <li>
                            <a href="{{ route('listing.walmart') }}">Listing Walmart</a>
                        </li>
                        <li>
                            <a href="{{ route('walmart.missing.ads') }}">Walmart Missing Ads
                                @php $walmartAdsMissingCount = \App\Http\Controllers\Campaigns\WalmartMissingAdsController::missingTotalCount(); @endphp
                                @if($walmartAdsMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ number_format($walmartAdsMissingCount) }}</span>
                                @endif
                            </a>
                        </li>
                        {{-- <li>
                                        <a href="{{ url('walmart-tabulator-view') }}">Walmart Pricing - CVR</a>
                                    </li> --}}

                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarGoogleShopping" aria-expanded="false"
                    aria-controls="sidebarGoogleShopping">
                    <span> Google Ads </span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarGoogleShopping">
                    <ul class="side-nav-third-level">
                        
                        <li>
                            <a href="{{ route('google.shopping.campaigns') }}">Google Shopping</a>
                        </li>
                        <li>
                            <a href="{{ route('google.shopping.ads.missing') }}" class="gs-ads-missing-nav">
                                Missing Google Shopping Ads
                                @php $gsAdsMissingCount = \App\Http\Controllers\Campaigns\GoogleShoppingAdsMissingController::missingTotalCount(); @endphp
                                @if($gsAdsMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $gsAdsMissingCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('google.shopping.audit') }}">Google Shopping Audit</a>
                        </li>
                        <li>
                            <a href="{{ route('google.shopping.campaigns.revised') }}">Revised (Neg KW)</a>
                        </li>
                        <li>
                            <a href="{{ route('google.neg-targeting') }}">Google N Cousin Targeting</a>
                        </li>
                        <li>
                            <a href="{{ route('google.serp.campaigns') }}">Google SERP Campaigns</a>
                        </li>
                        <li>
                            <a href="{{ route('google.serp.ads.missing') }}" class="gs-serp-ads-missing-nav">
                                Missing Google SERP Ads
                                @php $gsSerpAdsMissingCount = \App\Http\Controllers\Campaigns\GoogleSerpAdsMissingController::missingTotalCount(); @endphp
                                @if($gsSerpAdsMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $gsSerpAdsMissingCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('google.serp.audit') }}">Google SERP Audit</a>
                        </li>
                        <li>
                            <a href="{{ Route::has('google.youtube.ads.campaigns') ? route('google.youtube.ads.campaigns') : url('/google/shopping/youtube-ads') }}">Youtube ads</a>
                        </li>
                        <li>
                            <a href="{{ route('google.youtube.ads.missing') }}">YouTube Missing Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('tiktok.ads.missing') }}">TikTok Missing Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('pinterest.ads') }}">Pinterest Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('chatgpt.ads') }}">ChatGPT Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('chatgpt.ads.raw') }}">ChatGPT Ads Raw Data</a>
                        </li>
                        <li>
                            <a href="{{ route('reddit.ads') }}">Reddit Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('google.youtube.ads.audit') }}">Youtube Ads Audit</a>
                        </li>

                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarFacebook" aria-expanded="false"
                                aria-controls="sidebarFacebook">
                                <span> Facebook </span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarFacebook">
                                <ul class="side-nav-fourth-level">
                                    <li>
                                        <a href="{{ route('facebook.ads.master') }}">FB Video Ads</a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                    </ul>
                </div>
            </li>

            <!-- Aliexpress -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarAliexpress" aria-expanded="false"
                    aria-controls="sidebarAliexpress">
                    <span>Aliexpress</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarAliexpress">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('aliexpress.item.data') }}">AliExpress Data</a></li>
                        <!-- <li><a href="#">Aliexpress Analytics</a></li> -->

                        <li><a href="{{ route('listing.aliexpress') }}">Listing Aliexpress</a>
                        </li>

                        <li><a href="{{ route('aliexpress.pricing.view') }}">Aliexpress - Analytics</a>
                        </li>
                        <li><a href="{{ route('aliexpress.listing.variation.verify') }}">AliExpress Listing Variation Verify</a></li>
                        <li><a href="{{ route('aliexpress.lmp') }}">Aliexpress LMP</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'aliexpress']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>

            <!-- Alibaba -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarAlibaba" aria-expanded="false"
                    aria-controls="sidebarAlibaba">
                    <span>Alibaba</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarAlibaba">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('alibaba.item.data') }}">Alibaba Data</a></li>
                        <li><a href="{{ route('listing.alibaba') }}">Listing Alibaba</a></li>
                        <li><a href="{{ route('alibaba.analytics') }}">Alibaba Analytics</a></li>
                        <li><a href="{{ route('alibaba.bundle-discount') }}">Alibaba Bundle Discount</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'alibaba']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>

            <!-- Faire -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarFaire" aria-expanded="false"
                    aria-controls="sidebarFaire">
                    <span>Faire</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarFaire">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('faire.item.data') }}">Faire Data</a></li>
                        <li><a href="{{ route('faire.returns') }}">Faire Returns</a></li>
                        <li><a href="{{ route('faire.pricing.view') }}">Faire - Analytics</a></li>
                        <li><a href="{{ route('faire.listing.variation.verify') }}">Faire Listing Variation Verify</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'faire']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>
            <!-- TikTok 1 -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarTiktokShop" aria-expanded="false"
                    aria-controls="sidebarTiktokShop">
                    <span>TikTok 1</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarTiktokShop">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('listing.tiktokshop') }}">Listing Tiktok Shop</a>
                        </li>
                        <li><a href="{{ route('tiktok1.item.data') }}">TikTok 1 Data</a>
                        </li>
                        <li><a href="{{ route('tiktok.listing.variation.verify') }}">TikTok 1 Listing Variation Verify</a>
                        </li>
                        <li><a href="{{ route('tiktok.returns') }}">TikTok 1 Returns</a>
                        </li>
                        <li><a href="{{ route('tiktok.pricing') }}">TikTok 1 Shop - Analytics</a>
                        </li>
                        <li>
                            <a href="{{ route('tiktok1.ads.missing') }}">TikTok 1 Missing Ads
                                @php $tiktok1AdsMissingCount = \App\Http\Controllers\Campaigns\Tiktok1MissingAdsController::missingTotalCount(); @endphp
                                @if($tiktok1AdsMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ number_format($tiktok1AdsMissingCount) }}</span>
                                @endif
                            </a>
                        </li>
                        <li><a href="{{ route('tiktok.gmv.ads.raw') }}">GMV Tiktok Ads Raw Data</a>
                        </li>
                        <li><a href="{{ route('tiktok.gmv.max.campaigns') }}">GMV Max Campaigns</a>
                        </li>
                        <li><a href="{{ route('tiktok.dashboard') }}">Tiktok 1 shop GMV</a>
                        </li>
                        <li><a href="{{ route('tiktok.video.quality') }}">TikTok Video Quality</a>
                        </li>
                        <li><a href="{{ url('/tiktok/connect') }}" target="_blank" rel="noopener">TikTok 1 Connect (OAuth)</a>
                        </li>
                    </ul>
                </div>
            </li>
            <!-- TikTok 2 -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarTiktokShop2" aria-expanded="false"
                    aria-controls="sidebarTiktokShop2">
                    <span>TikTok 2</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarTiktokShop2">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('listing.tiktokshop2') }}">Listing TikTok 2</a>
                        </li>
                        <li><a href="{{ route('tiktok2.item.data') }}">TikTok 2 Data</a>
                        </li>
                        <li><a href="{{ route('tiktok2.listing.variation.verify') }}">TikTok 2 Listing Variation Verify</a>
                        </li>
                        <li><a href="{{ route('tiktok2.dashboard') }}">Tiktok 2 shop GMV</a>
                        </li>
                        <li><a href="{{ route('tiktok2.returns') }}">TikTok 2 Returns</a>
                        </li>
                        <li><a href="{{ route('tiktok2.pricing') }}">TikTok 2 Shop - Analytics</a>
                        </li>
                        <li><a href="{{ route('tiktok2.gmv.ads.raw') }}">GMV Tiktok 2 Ads Raw Data</a>
                        </li>
                        <li><a href="{{ route('tiktok2.gmv.max.campaigns') }}">GMV Max Campaigns (TikTok 2)</a>
                        </li>
                        <li>
                            <a href="{{ route('tiktok2.ads.missing') }}">TikTok 2 Missing Ads
                                @php $tiktok2AdsMissingCount = \App\Http\Controllers\Campaigns\Tiktok2MissingAdsController::missingTotalCount(); @endphp
                                @if($tiktok2AdsMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ number_format($tiktok2AdsMissingCount) }}</span>
                                @endif
                            </a>
                        </li>
                        <li><a href="{{ url('/tiktok2/connect') }}" target="_blank" rel="noopener">TikTok 2 Connect (OAuth)</a>
                        </li>
                    </ul>
                </div>
            </li>
            <!-- Mercari w Ship -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarMercariWShip" aria-expanded="false"
                    aria-controls="sidebarMercariWShip">
                    <span>Mercari w Ship</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarMercariWShip">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('mercariwship.item.data') }}">Mercari w Ship Data</a></li>
                        <li><a href="{{ route('mercari.wship.tabulator.view') }}">Mercari w Ship - Analytics</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'mercariwship']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>
            <!-- FB Marketplace -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarFBMarketplace" aria-expanded="false"
                    aria-controls="sidebarFBMarketplace">
                    <span>FB Marketplace</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarFBMarketplace">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('fbmarketplace.item.data') }}">FB Marketplace Data</a></li>
                        <li><a href="{{ route('fb.marketplace.tabulator.view') }}">Fb Marketplace - Analytics</a>
                        </li>

                        <li><a href="{{ route('listing.fbmarketplace') }}">Listing FB
                                Marketplace</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'fbmarketplace']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>
            <!-- PLS -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarPLS" aria-expanded="false"
                    aria-controls="sidebarPLS">
                    <span>PLS</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarPLS">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('pls.item.data') }}">Shopify PLS Data</a></li>
                        <li><a href="{{ route('pls.pricing') }}">PLS - Analytics</a></li>

                        <li><a href="{{ route('pls.sales') }}">PLS Sales (30 Days)</a></li>

                        <li><a href="{{ route('listing.pls') }}">Listing PLS</a></li>
                        <li><a href="{{ route('pls.listing.variation.verify') }}">PLS Listing Variation Verify</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'pls']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>


            <!-- Mercari w/o Ship -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarMercariWoShip" aria-expanded="false"
                    aria-controls="sidebarMercariWoShip">
                    <span>Mercari w/o Ship</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarMercariWoShip">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('mercariwoship.item.data') }}">Mercari w/o Ship Data</a></li>
                        <li><a href="{{ route('mercari.woship.tabulator.view') }}">Mercari w/o Ship - Analytics</a></li>

                        <li><a href="{{ route('listing.mercariwoship') }}">Listing Mercari w/o
                                Ship</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'mercariwoship']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>


            <!-- Shein -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarShein" aria-expanded="false"
                    aria-controls="sidebarShein">
                    <span>Shein</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarShein">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('shein.item.data') }}">Shein Data</a></li>
                        <li><a href="{{ url('shein-tabulator') }}">Shein Daily Data</a></li>
                        <li><a href="{{ route('listing.shein') }}">Listing Shein</a></li>
                        <li><a href="{{ route('shein.returns') }}">Shein Returns</a></li>
                        <li><a href="{{ route('shein.pricing.view') }}">Shein Pricing</a></li>
                        <li><a href="{{ route('shein.listing.variation.verify') }}">Shein Listing Variation Verify</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'shein']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>


            <!-- FB Shop -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarFBShop" aria-expanded="false"
                    aria-controls="sidebarFBShop">
                    <span>FB Shop</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarFBShop">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('fbshop.item.data') }}">FB Shop Data</a></li>
                        <li>
                            <a href="{{ route('zero.fbshop') }}">FB Shop 0 view</a>
                        </li>

                        <li><a href="{{ route('listing.fbshop') }}">Listing FB Shop</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'fbshop']) }}">Missing Ads</a></li>
                        <li><a href="{{ route('facebook.all.ads.sheet') }}">FB Shop In Channel</a></li>
                    </ul>
                </div>
            </li>
            <!-- Instagram Shop -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarInstagramShop" aria-expanded="false"
                    aria-controls="sidebarInstagramShop">
                    <span>Instagram Shop</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarInstagramShop">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('instagramshop.item.data') }}">Instagram Shop Data</a></li>
                        <li>
                            <a href="{{ route('instagram.analytics') }}">Instagram Shop - Analytics</a>
                        </li>
                        <li>
                            <a href="{{ route('instagram.shop.sold') }}">Instagram Shop Sales</a>
                        </li>
                        <li>
                            <a href="{{ route('zero.instagramshop') }}">Instagram Shop 0
                                view</a>
                        </li>

                        <li><a href="{{ route('listing.instagramshop') }}">Listing Instagram
                                Shop</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'instagramshop']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>

            <!-- Offer Up -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarOfferUp" aria-expanded="false"
                    aria-controls="sidebarOfferUp">
                    <span>Offer Up</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarOfferUp">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('offerup.item.data') }}">OfferUp Data</a></li>
                        <li><a href="{{ route('offerup.analytics') }}">Offer Up Analytics</a></li>
                    </ul>
                </div>
            </li>

            <!-- DH Gate -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarDhGate" aria-expanded="false"
                    aria-controls="sidebarDhGate">
                    <span>DH Gate</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarDhGate">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('dhgate.item.data') }}">DHgate Data</a></li>
                        <li><a href="{{ route('dhgate.analytics') }}">DH Gate Analytics</a></li>
                    </ul>
                </div>
            </li>

            <!-- CJ Dropshipping -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarCjDropshipping" aria-expanded="false"
                    aria-controls="sidebarCjDropshipping">
                    <span>CJ Dropshipping</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarCjDropshipping">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('cjdropshipping.item.data') }}">CJ Dropshipping Data</a></li>
                        <li><a href="{{ route('cjdropshipping.daily.sales') }}">CJ Dropshipping Sales Data</a></li>
                        <li><a href="{{ route('cjdropshipping.analytics') }}">CJ Dropshipping Analytics</a></li>
                    </ul>
                </div>
            </li>

            <!-- Bestbuy USA -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarBestbuyUSA" aria-expanded="false"
                    aria-controls="sidebarBestbuyUSA">
                    <span>Bestbuy USA</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarBestbuyUSA">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('bestbuyusa.item.data') }}">Best Buy USA Data</a></li>
                        <li><a href="{{ route('bestbuy.returns') }}">Best Buy Returns</a></li>
                        <li><a href="{{ route('bestbuy.pricing') }}">Best Buy Pricing</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'bestbuy']) }}">Missing Ads</a></li>
                        <li><a href="{{ route('bestbuy.listing.variation.verify') }}">Bestbuy Listing Variation Verify</a></li>
                        <li><a href="{{ route('zero.bestbuyusa') }}">Bestbuy USA 0 view</a></li>

                        <li><a href="{{ route('listing.bestbuyusa') }}">Listing Bestbuy USA</a>
                        </li>


                    </ul>
                </div>
            </li>

            <!-- Newegg -->
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarNewegg" aria-expanded="false"
                    aria-controls="sidebarNewegg">
                    <span>Newegg</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarNewegg">
                    <ul class="side-nav-third-level">
                        <li><a href="{{ route('neweggb2c.item.data') }}">Newegg B2C Data</a></li>
                        <li><a href="{{ route('neweggb2b.item.data') }}">Newegg B2B Data</a></li>
                        <li><a href="{{ route('newegg.returns') }}">Newegg Returns</a></li>
                        <li><a href="{{ route('newegg.pricing.view') }}">Newegg Pricing</a></li>
                        <li><a href="{{ route('newegg.b2b.pricing') }}">Newegg B2B</a></li>
                        <li><a href="{{ route('newegg.listing.variation.verify') }}">Newegg Listing Variation Verify</a></li>
<li><a href="{{ route('channel.ads.missing', ['channel' => 'newegg']) }}">Missing Ads</a></li>
                    </ul>
                </div>
            </li>

        </ul>
    </div>
    </li>

            <li class="side-nav-item">
                <a href="{{ url('ai-title-manager') }}" class="side-nav-link">
                    <i class="ri-magic-line"></i>
                    <span>Marketplace AI Title </span>
                </a>
            </li>

            {{-- Marketplace Sync (Reverb, Amazon, eBay, Walmart) --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarMarketplaceSync" aria-expanded="false" aria-controls="sidebarMarketplaceSync" class="side-nav-link">
                    <i class="ri-store-2-line"></i>
                    <span>Marketplace Sync</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarMarketplaceSync">
                    <ul class="side-nav-second-level">
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarMarketplaceReverb" aria-expanded="false" aria-controls="sidebarMarketplaceReverb">
                                <span>Reverb</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarMarketplaceReverb">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('marketplace.products', 'reverb') }}">Products</a></li>
                                    <li><a href="{{ route('marketplace.orders', 'reverb') }}">Orders</a></li>
                                    <li><a href="{{ route('marketplace.settings', 'reverb') }}">Settings</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarMarketplaceAmazon" aria-expanded="false" aria-controls="sidebarMarketplaceAmazon">
                                <span>Amz</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarMarketplaceAmazon">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('marketplace.products', 'amazon') }}">Products</a></li>
                                    <li><a href="{{ route('marketplace.orders', 'amazon') }}">Orders</a></li>
                                    <li><a href="{{ route('marketplace.settings', 'amazon') }}">Settings</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarMarketplaceEbay" aria-expanded="false" aria-controls="sidebarMarketplaceEbay">
                                <span>eBay</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarMarketplaceEbay">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('marketplace.products', 'ebay') }}">Products</a></li>
                                    <li><a href="{{ route('marketplace.orders', 'ebay') }}">Orders</a></li>
                                    <li><a href="{{ route('marketplace.settings', 'ebay') }}">Settings</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarMarketplaceWalmart" aria-expanded="false" aria-controls="sidebarMarketplaceWalmart">
                                <span>Walmart</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarMarketplaceWalmart">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('marketplace.products', 'walmart') }}">Products</a></li>
                                    <li><a href="{{ route('marketplace.orders', 'walmart') }}">Orders</a></li>
                                    <li><a href="{{ route('marketplace.settings', 'walmart') }}">Settings</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#sidebarMarketplaceTopDawg" aria-expanded="false" aria-controls="sidebarMarketplaceTopDawg">
                                <span>TopDawg</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="sidebarMarketplaceTopDawg">
                                <ul class="side-nav-third-level">
                                    <li><a href="{{ route('topdawg.pricing') }}">Pricing / Analytics</a></li>
                                    <li><a href="{{ route('topdawg.sales.dashboard') }}">Top Dawg Sales Data</a></li>
                                    <li><a href="{{ route('marketplace.products', 'topdawg') }}">Products</a></li>
                                    <li><a href="{{ route('marketplace.orders', 'topdawg') }}">Orders</a></li>
                                    <li><a href="{{ route('marketplace.settings', 'topdawg') }}">Settings</a></li>
                                </ul>
                            </div>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/pricing-master-cvr') }}" class="side-nav-link">
                    <i class="ri-file-line"></i>
                    <span>Master Analytics</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/price-increase') }}" class="side-nav-link">
                    <i class="ri-arrow-up-circle-line"></i>
                    <span>Price Increase</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('pricing.errors.fix') }}" class="side-nav-link pricing-errors-fix-nav">
                    <i class="ri-error-warning-line"></i>
                    <span>Pricing Errors Fix</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('pricing.by.channel') }}" class="side-nav-link">
                    <i class="ri-price-tag-3-line"></i>
                    <span>Pricing by Channel</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('views.master') }}" class="side-nav-link">
                    <i class="ri-eye-line"></i>
                    <span>Views Master</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/wmpnm-dil') }}" class="side-nav-link">
                    <i class="ri-bar-chart-grouped-line"></i>
                    <span>WMPNM Dil</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('master.dil.rules') }}" class="side-nav-link">
                    <i class="ri-equalizer-line"></i>
                    <span>Master Dil Rule</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('marketplace.percentage') }}" class="side-nav-link">
                    <i class="ri-percent-line"></i>
                    <span>Marketplace %</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ url('/sold-master') }}" class="side-nav-link">
                    <i class="ri-shopping-cart-line"></i>
                    <span>Sales by Value</span>
                </a>
            </li>




            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarPagess" aria-expanded="false"
                    aria-controls="sidebarPagess" class="side-nav-link">
                    <i class="ri-pages-line"></i>
                    <span>PM Product Masters</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="sidebarPagess">
                    <ul class="side-nav-second-level">

                        <li>
                            <a href="{{ route('product.master') }}">CP Masters</a>
                        </li>
                        <li>
                            <a href="{{ route('masters.barcode') }}">Masters Barcode</a>
                        </li>
                        <li>
                            <a href="{{ route('barcode.image') }}" target="_blank" rel="noopener">Barcode Image</a>
                        </li>
                        <li>
                            <a href="{{ route('category.masters') }}">Category Masters</a>
                        </li>
                        <li>
                            <a href="{{ route('id.master') }}">ID Master</a>
                        </li>
                        <li>
                            <a href="{{ route('dim.wt.master') }}">
                                Dim Wt Items
                                @php $dimWtNotVerifiedCount = \App\Http\Controllers\PurchaseMaster\CategoryController::notVerifiedCountForSidebar(); @endphp
                                @if($dimWtNotVerifiedCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $dimWtNotVerifiedCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('dim.wt.master.ctn') }}">Dim Wt CTN</a>
                        </li>
                        <li>
                            <a href="{{ route('qc.upgrade') }}">QC Upgrade</a>
                        </li>
                        <li>
                            <a href="{{ route('qc.masters') }}">QC Masters</a>
                        </li>
                        <li>
                            <a href="{{ route('shipping.master') }}">Shipping Master</a>
                        </li>
                        <li>
                            <a href="{{ route('shipping.page.issues') }}">Shipping Cost Issue</a>
                        </li>
                        <li>
                            <a href="{{ route('general.specific.master') }}">General Specific Masters</a>
                        </li>
                        <li>
                            <a href="{{ route('reverb.listing.master') }}">Reverb Listing Master</a>
                        </li>
                        <li>
                            <a href="{{ route('compliance.master') }}">
                                Compliance Masters
                                @php $complianceMissingCount = \App\Http\Controllers\PurchaseMaster\CategoryController::missingComplianceCountForSidebar(); @endphp
                                <span class="badge bg-danger rounded-pill compliance-missing-sidebar-badge" title="SKUs with any REQ compliance field" @if($complianceMissingCount <= 0) style="display:none" @endif>{{ number_format($complianceMissingCount) }}</span>
                            </a>
                        </li>
                        @php
                            $compliancePagesMenu = \App\Support\Compliance\CompliancePages::withCounts();
                            $compliancePagesTotal = array_sum(array_column($compliancePagesMenu, 'count'));
                        @endphp
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#compliancePagesMenu" aria-expanded="{{ request()->routeIs('compliance.page.*') ? 'true' : 'false' }}" aria-controls="compliancePagesMenu">
                                <span>Compliance Pages</span>
                                <span class="badge bg-danger rounded-pill cm-field-sidebar-total" title="Total missing REQ across all compliance pages" @if($compliancePagesTotal <= 0) style="display:none" @endif>{{ number_format($compliancePagesTotal) }}</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse {{ request()->routeIs('compliance.page.*') ? 'show' : '' }}" id="compliancePagesMenu">
                                <ul class="side-nav-third-level">
                                    @foreach($compliancePagesMenu as $cpPage)
                                        <li>
                                            <a href="{{ route($cpPage['route']) }}">
                                                {{ $cpPage['title'] }}
                                                <span class="badge bg-danger rounded-pill cm-field-sidebar-badge" data-field="{{ $cpPage['field'] }}" title="{{ $cpPage['label'] }} REQ missing" @if($cpPage['count'] <= 0) style="display:none" @endif>{{ number_format($cpPage['count']) }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </li>
                        <li>
                            <a href="{{ route('packing.instructions.master') }}">Packing Carton</a>
                        </li>
                        <li>
                            <a href="{{ route('a.plus.images.master') }}">Listing Audit</a>
                        </li>
                        <li>
                            <a href="{{ route('keywords.master') }}">Keywords Master</a>
                        </li>
                        
                        <li>
                            <a href="{{ route('package.includes.master') }}">Package Includes Master</a>
                        </li>
                        <li>
                            <a href="{{ route('qa.master') }}">Q&A Master</a>
                        </li>
                        <li>
                            <a href="{{ route('competitors.master') }}">Competitors Master</a>
                        </li>
                        <li>
                            <a href="{{ route('target.keywords.master') }}">Target Keywords Master</a>
                        </li>
                        <li>
                            <a href="{{ route('target.products.master') }}">Target Products Master</a>
                        </li>

                        <li>
                            <a href="{{ route('tag.lines.master') }}">Tag lines Masters</a>
                        </li>
                        <li>
                            <a href="{{ route('group.master') }}">Group Masters</a>
                        </li>
                        <li>
                            <a href="{{ route('seo.keywords.master') }}">SEO Keywords master</a>
                        </li>
                        <li>
                            <a href="{{ route('title.master') }}">Title Master</a>
                        </li>
                        <li>
                            <a href="{{ route('msrp.master') }}">MSRP Master</a>
                        </li>
                        <li>
                            <a href="{{ route('sku-images.push-status') }}">SKU Image Push Status</a>
                        </li>
                        <li>
                            <a href="{{ route('image.master') }}">Image Master</a>
                        </li>
                        <li>
                            <a href="{{ route('image.audit') }}">Image Audit</a>
                        </li>
                        <li>
                            <a href="{{ route('variation.name.thumbnail') }}">variation name / thumbnail</a>
                        </li>
                        <li>
                            <a href="{{ route('variation.master') }}">Variation Master</a>
                        </li>
                        <li>
                            <a href="{{ route('raw.images') }}">
                                Raw Images
                                @php $rawImagesMissingCount = \App\Http\Controllers\ProductMaster\RawImagesController::missingCountForSidebar(); @endphp
                                @if($rawImagesMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $rawImagesMissingCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('raw.images.batch.coo') }}">
                                Raw Images (Batch +COO)
                                @php $rawImagesBatchCooMissingCount = \App\Http\Controllers\ProductMaster\RawImagesController::missingCountForSidebar(\App\Models\ProductRawImage::KIND_BATCH_COO); @endphp
                                @if($rawImagesBatchCooMissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $rawImagesBatchCooMissingCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ \Illuminate\Support\Facades\Route::has('raw.images.hero.2') ? route('raw.images.hero.2') : url('/raw-images-hero-2') }}">
                                Hero Image 2
                                @php $rawImagesHero2MissingCount = \App\Http\Controllers\ProductMaster\RawImagesController::missingCountForSidebar(\App\Models\ProductRawImage::KIND_HERO_2); @endphp
                                @if($rawImagesHero2MissingCount > 0)
                                    <span class="badge bg-danger rounded-pill">{{ $rawImagesHero2MissingCount }}</span>
                                @endif
                            </a>
                        </li>
                        <li>
                            <a href="{{ \Illuminate\Support\Facades\Route::has('raw.images.hero.nowm') ? route('raw.images.hero.nowm') : url('/hero-image-without-watermark') }}">
                                Hero Image Without Watermark
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('video.master') }}">Video Master</a>
                        </li>
                        <li>
                            <a href="{{ route('bullet.points') }}">Bullet Points Master</a>
                        </li>
                        <li>
                            <a href="{{ route('videos.master') }}">Videos Master</a>
                        </li>
                        <li>
                            <a href="{{ route('videos.for.ads') }}">Videos for Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('video.for.ds') }}">FB Video Ads</a>
                        </li>
                        <li>
                            <a href="{{ route('product.description') }}">Description Master</a>
                        </li>
                        <li>
                            <a href="{{ route('about.brand') }}">About Brand</a>
                        </li>
                        <li>
                            <a href="{{ route('technical.specifications') }}">Technical Specifications</a>
                        </li>
                        <li>
                            <a href="{{ route('description.for.html') }}">Description For HTML</a>
                        </li>
                        <li>
                            <a href="{{ route('images.a.plus.content') }}">Images A+ Content</a>
                        </li>
                        <li>
                            <a href="{{ route('a.plus.content') }}">A+ Content</a>
                        </li>
                        <li>
                            <a href="{{ route('features') }}">Features</a>
                        </li>

                        <li>
                            <a href="{{ route('costprice.analysis') }}">Cost Price Analysis</a>
                        </li>

                        <li>
                            <a href="{{ route('movement.analysis') }}">Movement Analysis Count</a>
                        </li>
                        <li>
                            <a href="{{ route('movement.analysis.table') }}">Movement Analysis</a>
                        </li>
                        <li>
                            <a href="{{ route('sales.by.dil.slab') }}">Sales by Dil Slab</a>
                        </li>
                        <li>
                            <a href="{{ route('tobedc.list') }}">2BDC</a>
                        </li>

                        <li>
                            <a href="/pages/transit-analysis">Transit Analysis</a>                        </li>
                        <li>
                            <a href="{{ route('pRoi.analysis') }}">Profit & ROI Analysis</a>
                        </li>
                        <li>
                            <a href="{{ route('return.analysis') }}">Returns Analysis</a>
                        </li>
                        <li>
                            <a href="{{ route('stock.analysis') }}">Stock Verification</a>
                        </li>
                        <li>
                            <a href="{{ route('shortfall.analysis') }}">Shortfall Analysis</a>
                        </li>
                    </ul>

                </div>
            </li>


            {{-- Sourcing: its own section. Products here are NOT in CP Masters or other pages; only Purchase Forecast Analysis and Purchase Order show them. --}}
            <li class="side-nav-item">
                <a href="{{ route('sourcing.products.index') }}" class="side-nav-link">
                    <i class="ri-search-eye-line"></i>
                    <span>Sourcing</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#suppliers" aria-expanded="false" aria-controls="suppliers"
                    class="side-nav-link">
                    <i class="ri-group-line"></i>
                    <span>Purchase</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="suppliers">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('category.list') }}">Purchase Categories</a>
                        </li>
                        <li>
                            <a href="{{ route('mfr.category.supplier') }}">MFR Category - Supplier <span class="badge bg-danger rounded-pill ms-1" data-mfr-low-badge style="display:none">0</span></a>
                        </li>
                        <li>
                            <a href="{{ route('supplier.list') }}">Purchase Suppliers</a>
                        </li>
                        <li>
                            <a href="{{ route('forecast.analysis') }}">Purchase Forecast Analysis</a>
                        </li>
                        <li>
                            <a href="{{ route('product.ranking') }}">Product Ranking</a>
                        </li>
                        <li>
                            <a href="{{ route('potential.sale.loss') }}">Potential Sale Loss</a>
                        </li>
                        <li>
                            <a href="{{ route('forecast.analysis.spare-parts') }}">Spare Parts Purchase Sheet</a>
                        </li>
                        <li>
                            <a href="{{ route('to.order.analysis') }}">Purchase Order</a>
                        </li>
                        <li>
                            <a href="{{ route('list-all-purchase-orders') }}">Purchase Contract</a>
                        </li>
                        <li>
                            <a href="{{ route('purchase.index') }}">Purchase</a>
                        </li>
                        <li class="side-nav-item">
                            <a data-bs-toggle="collapse" href="#ledger" aria-expanded="false" aria-controls="ledger">
                                <span>Purchase Ledger</span>
                                <span class="menu-arrow"></span>
                            </a>
                            <div class="collapse" id="ledger">
                                <ul class="side-nav-third-level">
                                    <li>
                                        <a href="{{ route('ledger.advance.payments') }}">Purchase Advance & Payments</a>
                                    </li>
                                    <li>
                                        <a href="{{ route('supplier.ledger') }}">Purchase Supplier Ledger</a>
                                    </li>
                                </ul>
                            </div>
                        </li>

                        <li>
                            <a href="{{ route('mfrg.in.progress') }}">Purchase MIP</a>
                        </li>
                        <li>
                            <a href="{{ route('comparison.index') }}">Purchase Comparison</a>
                        </li>
                        <li>
                            <a href="{{ route('purchase.specific.index') }}">Purchase Specific</a>
                        </li>
                        <li>
                            <a href="{{ route('purchase.description.index') }}">Purchase Description</a>
                        </li>
                        <li>
                            <a href="{{ route('purchase.specific.siblings.index') }}">Purchase Specific Siblings</a>
                        </li>
                        <li>
                            <a href="{{ url('/purchase-master/sku-link-lmp') }}">Purchase SKU Link LMP</a>
                        </li>
                        <li>
                            <a href="{{ route('ads.link.index') }}">Purchase Ads Link</a>
                        </li>
                        <li>
                            <a href="{{ route('ready.to.ship') }}">Purchase Ready To Ship</a>
                        </li>
                        <li>
                            <a href="{{ route('transit') }}">Purchase Transit</a>
                        </li>
                        <li>
                            <a href="{{ route('china.load') }}">Purchase China Load</a>
                        </li>
                        <li>
                            <a href="{{ route('china.inventory.followup') }}">China Inventory Followup</a>
                        </li>
                        <li>
                            <a href="{{ route('transit.container.details') }}">Transit Container INV</a>
                        </li>
                        <li>
                            <a href="{{ route('arrived.container') }}">Arrived Container</a>
                        </li>
                        <li>
                            <a href="{{ route('qc.container') }}">QC Container</a>
                        </li>
                        <li>
                            <a href="{{ route('pricing.container') }}">Pricing Container</a>
                        </li>
                        <li>
                            <a href="{{ route('inv.verify.container') }}">Inv Verify Container</a>
                        </li>
                        <li>
                            <a href="{{ route('container.summary') }}">Container Summary</a>
                        </li>
                        {{-- <li>
                            <a href="{{ route('transit.container.changes') }}">Purchase Transit Container Changes</a>
                        </li>
                        <li>
                            <a href="{{ route('transit.container.new') }}">Purchase Transit Container New</a>
                        </li> --}}
                        <li>
                            <a href="{{ route('container.planning') }}">Container Planning</a>
                        </li>
                        <li>
                            <a href="{{ route('container.quotations') }}">Quotations Container</a>
                        </li>
                        <li>
                            <a href="{{ route('on.sea.transit') }}">Purchase On Sea Transit</a>
                        </li>
                        <li>
                            <a href="{{ route('on.road.transit') }}">Purchase On Road Transit</a>
                        </li>
                        <li>
                            <a href="{{ route('quality.enhance') }}">Purchase Quality Enhance</a>
                        </li>
                        <li>
                            <a href="{{ route('inventory.index') }}">Purchase Inventory Warehouse</a>
                        </li>
                        <li>
                            <a href="{{ route('scope-of-improvement.index') }}">Purchase Scope of Improvement</a>
                        </li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('resources.index') }}" class="side-nav-link {{ request()->routeIs('resources.*') ? 'active' : '' }}">
                    <i class="ri-folder-shared-line"></i>
                    <span> Resources </span>
                </a>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('help-desk-faqs.index') }}" class="side-nav-link {{ request()->routeIs('help-desk-faqs.*') ? 'active' : '' }}">
                    <i class="ri-question-answer-line"></i>
                    <span> Help Desk FAQs, FFP </span>
                </a>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarResourcesMaster" aria-expanded="{{ request()->routeIs('resources-master.*') ? 'true' : 'false' }}" aria-controls="sidebarResourcesMaster"
                    class="side-nav-link {{ request()->routeIs('resources-master.*') ? 'active' : '' }}">
                    <i class="ri-folder-shield-2-line"></i>
                    <span> Resources Master </span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ request()->routeIs('resources-master.*') ? 'show' : '' }}" id="sidebarResourcesMaster">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('resources-master.section', 'rr_files') }}" class="{{ request()->is('resources-master/section/rr_files') ? 'active' : '' }}">R&amp;R Files</a>
                        </li>
                        <li>
                            <a href="{{ route('resources-master.section', 'training_resources') }}" class="{{ request()->is('resources-master/section/training_resources') ? 'active' : '' }}">Training Resources</a>
                        </li>
                        <li>
                            <a href="{{ route('resources-master.section', 'media_gallery') }}" class="{{ request()->is('resources-master/section/media_gallery') ? 'active' : '' }}">Media Gallery</a>
                        </li>
                        <li>
                            <a href="{{ route('resources-master.section', 'links_videos') }}" class="{{ request()->is('resources-master/section/links_videos') ? 'active' : '' }}">Links / Videos</a>
                        </li>
                        <li>
                            <a href="{{ route('resources-master.dashboard') }}" class="{{ request()->routeIs('resources-master.dashboard') ? 'active' : '' }}">Overview</a>
                        </li>
                    </ul>
                </div>
            </li>

            {{-- Review Intelligence --}}
            <li class="side-nav-item">
                <a href="{{ route('reviews.index') }}" class="side-nav-link {{ request()->routeIs('reviews.*') ? 'active' : '' }}">
                    <i class="ri-star-smile-line"></i>
                    <span>Review Intelligence</span>
                    @php $openAlertCount = \App\Models\ReviewAlert::where('status','open')->count(); @endphp
                    @if($openAlertCount > 0)
                        <span class="badge bg-danger rounded-pill ms-auto">{{ $openAlertCount }}</span>
                    @endif
                </a>
            </li>

            {{-- Reviews (all marketplaces → Shopify) --}}
            <li class="side-nav-item">
                <a href="{{ route('mpreviews.index') }}" class="side-nav-link {{ request()->routeIs('mpreviews.*') ? 'active' : '' }}">
                    <i class="ri-chat-heart-line"></i>
                    <span>Reviews</span>
                </a>
            </li>

            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#salesDashboard" aria-expanded="false"
                    aria-controls="salesDashboard" class="side-nav-link">
                    <i class="ri-bar-chart-line"></i>
                    <span>Sales Data</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse" id="salesDashboard">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('ebay.daily.sales') }}">eBay Sales Data</a>
                        </li>
                        <li>
                            <a href="{{ route('ebay2.daily.sales') }}">eBay 2 Sales Data</a>
                        </li>

                        <li>
                            <a href="{{ url('/ebay3/daily-sales') }}">eBay 3 Sales Data</a>
                        </li>

                        <li>
                            <a href="{{ route('topdawg.sales.dashboard') }}">TopDawg Sales Data</a>
                        </li>

                        <li>
                            <a href="{{ url('amazon/daily-sales') }}">Amz Sales Data</a>
                        </li>
                        <li>
                            <a href="{{ url('doba/daily-sales') }}">Doba Sales Data</a>
                        </li>
                        <li>
                            <a href="{{ route('cjdropshipping.daily.sales') }}">CJ Dropshipping Sales Data</a>
                        </li>

                        <li><a href="{{ url('temu-tabulator') }}">Temu Sales Data</a></li>
                        <li><a href="{{ route('temu.traffic.boost') }}">Temu Traffic Boost</a></li>

                        <li><a href="{{ url('temu2-tabulator') }}">Temu 2 Sales Data</a></li>

                        <li><a href="{{ url('temu3-tabulator') }}">Temu 3 Sales Data</a></li>

                        <li><a href="{{ url('shein-tabulator') }}">Shein Sales Data</a></li>

                        <li><a href="{{ url('mercari-with-ship') }}">Mercari With Ship Sales</a></li>

                        <li><a href="{{ url('mercari-without-ship') }}">Mercari Without Ship Sales</a></li>

                        <li><a href="{{ url('aliexpress-tabulator') }}">Aliexpress Sales Data</a></li>

                        <li><a href="{{ route('alibaba.daily.sales') }}">Alibaba Sales Data</a></li>


                        <li><a href="{{ url('shopify-b2c/daily-sales') }}">Shopify B2C Sales</a></li>

                        <li><a href="{{ url('shopify-b2b/daily-sales') }}">Shopify B2B Sales</a></li>

                        <li><a href="{{ route('bestbuy.daily.sales') }}">Best Buy Sales Data</a></li>

                        <li><a href="{{ route('newegg.daily.sales') }}">Newegg Sales Data</a></li>

                        <li><a href="{{ route('newegg.pricing.view') }}">Newegg Pricing</a></li>

                        <li><a href="{{ route('newegg.b2b.pricing') }}">Newegg B2B</a></li>

                        <li><a href="{{ route('newegg.listing.variation.verify') }}">Newegg Listing Variation Verify</a></li>

                        <li><a href="{{ route('macys.daily.sales') }}">Macy's Sales Data</a></li>

                        <li><a href="{{ route('purchasing.power.sales') }}">Purchasing Power Sales Data</a></li>

                        <li><a href="{{ route('tiktok.daily.sales') }}">TikTok Sales Data</a></li>

                        <li><a href="{{ route('faire.tabulator.view') }}">Faire Sales Data</a></li>

                        <li><a href="{{ route('tiktok.two.daily.sales') }}">TikTok 2 Sales Data</a></li>

                        <li><a href="{{ route('depop.sheet') }}">Depop Sheet Data</a></li>

                        <li><a href="{{ route('vinted.sheet') }}">Vinted Sheet Data</a></li>

                        <li><a href="{{ route('walmart.daily.sales') }}">Walmart Sales Data</a></li>

                        <li><a href="{{ route('wayfair.daily.sales') }}">Wayfair Sales Data</a></li>

                        <li><a href="{{ route('facebook.marketplace') }}">FB Sales</a></li>

                        <li><a href="{{ route('instagram.shop.sold') }}">Instagram Shop Sales</a></li>
                    </ul>
                </div>
            </li>

            <li class="side-nav-item">
                <a href="{{ route('customer.care.shipping') }}" class="side-nav-link">
                    <i class="ri-truck-line"></i>
                    <span>Shipping</span>
                </a>
            </li>

            {{-- Team Management --}}
            @can('team.management.view')
            @php
                $teamMgmtActive = request()->routeIs('users.add')
                    || request()->routeIs('user-settings.*')
                    || (request()->routeIs('payroll.*') && Gate::allows('payroll.manage'));
            @endphp
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#userManagement" aria-expanded="{{ $teamMgmtActive ? 'true' : 'false' }}" aria-controls="userManagement"
                    class="side-nav-link {{ $teamMgmtActive ? 'active' : '' }}">
                    <i class="ri-user-settings-line"></i>
                    <span>Team Management</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ $teamMgmtActive ? 'show' : '' }}" id="userManagement">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('users.add') }}" class="{{ request()->routeIs('users.add') ? 'active' : '' }}">
                                <i class="ri-user-add-line me-2"></i>Users
                            </a>
                        </li>
                        @can('user.settings.manage')
                        <li>
                            <a href="{{ route('user-settings.index') }}" class="{{ request()->routeIs('user-settings.*') ? 'active' : '' }}">
                                <i class="ri-user-settings-line me-2"></i>User Settings
                            </a>
                        </li>
                        @endcan
                        @can('payroll.manage')
                        <li>
                            <a href="{{ route('payroll.index') }}" class="{{ request()->routeIs('payroll.*') ? 'active' : '' }}">
                                <i class="ri-wallet-3-line me-2"></i>Salary
                            </a>
                        </li>
                        @endcan
                    </ul>
                </div>
            </li>
            @endcan

            {{-- User --}}

            @php
                $userMenuActive = request()->routeIs('roles')
                    || request()->routeIs('users.add')
                    || request()->routeIs('user-settings.*')
                    || request()->routeIs('permissions')
                    || request()->routeIs('permissions.view')
                    || request()->routeIs('attendance.monitor*')
                    || request()->routeIs('attendance.employee')
                    || request()->routeIs('attendance.summary*')
                    || request()->routeIs('attendance.speed-test')
                    || request()->routeIs('attendance.payroll*')
                    || request()->routeIs('attendance.agent')
                    || request()->routeIs('indeed')
                    || request()->routeIs('followup.*')
                    || request()->routeIs('org.mails');
            @endphp
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarPages1" aria-expanded="{{ $userMenuActive ? 'true' : 'false' }}" aria-controls="sidebarPages1"
                    class="side-nav-link {{ $userMenuActive ? 'active' : '' }}">
                    <i class="ri-user-line"></i>
                    <span>User</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ $userMenuActive ? 'show' : '' }}" id="sidebarPages1">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('roles') }}" class="{{ request()->routeIs('roles') ? 'active' : '' }}">Roles</a>
                        </li>
                        <li>
                            <a href="{{ route('users.add') }}" class="{{ request()->routeIs('users.add') ? 'active' : '' }}">Add User</a>
                        </li>
                        <li>
                            <a href="{{ route('org.mails') }}" class="{{ request()->routeIs('org.mails') ? 'active' : '' }}">Org Mails</a>
                        </li>
                        <li>
                            <a href="{{ route('followup.index') }}" class="{{ request()->routeIs('followup.*') ? 'active' : '' }}">Followup</a>
                        </li>
                        @can('user.settings.manage')
                        <li>
                            <a href="{{ route('user-settings.index') }}" class="{{ request()->routeIs('user-settings.*') ? 'active' : '' }}">User Settings</a>
                        </li>
                        @endcan
                        <li>
                            <a href="{{ route('permissions') }}" class="text-danger bg-light {{ request()->routeIs('permissions') ? 'active' : '' }}"><i
                                    class="ri-error-warning-line text-danger"></i> Reset Permission</a>
                        </li>
                        <li>
                            <a href="{{ route('permissions.view') }}" class="{{ request()->routeIs('permissions.view') ? 'active' : '' }}">View Permissions</a>
                        </li>
                        @if(\App\Support\AttendanceAccess::canViewSummary())
                        <li>
                            <a href="{{ route('attendance.summary') }}" class="{{ request()->routeIs('attendance.summary*') || request()->routeIs('attendance.monitor*') || request()->routeIs('attendance.employee') || request()->routeIs('attendance.live.team') ? 'active' : '' }}">
                                <i class="ri-group-line me-2"></i>Team Monitoring
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('attendance.speed-test') }}" class="{{ request()->routeIs('attendance.speed-test') ? 'active' : '' }}">
                                <i class="ri-speed-up-line me-2"></i>Speed Test
                            </a>
                        </li>
                        @endif
                        @if(\App\Support\AttendanceAccess::canSeeMonitorExtras())
                        <li>
                            <a href="{{ route('attendance.live.team') }}" class="{{ request()->routeIs('attendance.live.team') ? 'active' : '' }}">
                                <i class="ri-vidicon-line me-2"></i>Team Monitor Video
                            </a>
                        </li>
                        @endif
                        @if(\App\Support\AttendanceAccess::canViewEmployeeCamera())
                        <li>
                            <a href="{{ route('attendance.camera-access') }}" class="{{ request()->routeIs('attendance.camera-access*') ? 'active' : '' }}">
                                <i class="ri-camera-line me-2"></i>Camera Access
                            </a>
                        </li>
                        @endif
                        @if(\App\Support\AttendanceAccess::canManageShifts())
                        <li>
                            <a href="{{ route('attendance.shifts') }}" class="{{ request()->routeIs('attendance.shifts*') ? 'active' : '' }}">
                                <i class="ri-time-line me-2"></i>Shift Timings
                            </a>
                        </li>
                        @endif
                        <li>
                            <a href="{{ route('attendance.payroll.index') }}" class="{{ request()->routeIs('attendance.payroll*') ? 'active' : '' }}">
                                <i class="ri-wallet-3-line me-2"></i>Payroll
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('attendance.agent') }}" class="{{ request()->routeIs('attendance.agent') ? 'active' : '' }}">
                                <i class="ri-computer-line me-2"></i>Desktop Agent
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('indeed') }}" class="{{ request()->routeIs('indeed') ? 'active' : '' }}">
                                <i class="ri-briefcase-4-line me-2"></i>Indeed
                            </a>
                        </li>
                    </ul>
                </div>

            </li>

            {{-- Warehouse Management System (WMS) --}}
            <li class="side-nav-item">
                <a data-bs-toggle="collapse" href="#sidebarWms" aria-expanded="{{ request()->routeIs('wms.*') ? 'true' : 'false' }}" aria-controls="sidebarWms"
                    class="side-nav-link {{ request()->routeIs('wms.*') ? 'active' : '' }}">
                    <i class="ri-building-4-line"></i>
                    <span>Warehouse (WMS)</span>
                    <span class="menu-arrow"></span>
                </a>
                <div class="collapse {{ request()->routeIs('wms.*') ? 'show' : '' }}" id="sidebarWms">
                    <ul class="side-nav-second-level">
                        <li>
                            <a href="{{ route('wms.structure') }}" class="{{ request()->routeIs('wms.structure') ? 'active' : '' }}">Structure</a>
                        </li>
                        <li>
                            <a href="{{ route('wms.inventory') }}" class="{{ request()->routeIs('wms.inventory') ? 'active' : '' }}">By location</a>
                        </li>
                        <li>
                            <a href="{{ route('wms.scan') }}" class="{{ request()->routeIs('wms.scan') ? 'active' : '' }}">Scan</a>
                        </li>
                        <li>
                            <a href="{{ route('wms.pick') }}" class="{{ request()->routeIs('wms.pick') ? 'active' : '' }}">Pick</a>
                        </li>
                        <li>
                            <a href="{{ route('wms.putaway') }}" class="{{ request()->routeIs('wms.putaway') ? 'active' : '' }}">Putaway</a>
                        </li>
                        <li>
                            <a href="{{ route('wms.locate') }}" class="{{ request()->routeIs('wms.locate') ? 'active' : '' }}">Locate</a>
                        </li>
                        <li>
                            <a href="{{ route('wms.movements') }}" class="{{ request()->routeIs('wms.movements') ? 'active' : '' }}">History</a>
                        </li>
                    </ul>
                </div>
            </li>
    </ul>
    <!--- End Sidemenu -->

    <div class="clearfix"></div>
</div>
</div>
<!-- ========== Left Sidebar End ========== -->

<style>
    /* Keep Missing badge beside the label (theme defaults pin .badge to absolute right). */
    .side-nav a.amz-ads-missing-nav {
        padding-right: calc(var(--tz-menu-item-padding-x, 0.75rem) * 1.5) !important;
    }
    .side-nav a.amz-ads-missing-nav > .badge {
        position: static !important;
        display: inline-block;
        vertical-align: middle;
        margin: 0 0 0 0.35rem !important;
        top: auto !important;
        right: auto !important;
        transform: none !important;
    }

    /* Amz Listing Variation Verify — mismatch count beside label. */
    .side-nav a.amz-lvv-mismatch-nav {
        padding-right: calc(var(--tz-menu-item-padding-x, 0.75rem) * 1.5) !important;
    }
    .side-nav a.amz-lvv-mismatch-nav > .badge {
        position: static !important;
        display: inline-block;
        vertical-align: middle;
        margin: 0 0 0 0.35rem !important;
        top: auto !important;
        right: auto !important;
        transform: none !important;
    }

    /* Keep Missing Google Shopping / SERP Ads badges beside the label. */
    .side-nav a.gs-ads-missing-nav,
    .side-nav a.gs-serp-ads-missing-nav,
    .side-nav a.temu-ads-missing-nav {
        padding-right: calc(var(--tz-menu-item-padding-x, 0.75rem) * 1.5) !important;
    }
    .side-nav a.gs-ads-missing-nav > .badge,
    .side-nav a.gs-serp-ads-missing-nav > .badge,
    .side-nav a.temu-ads-missing-nav > .badge {
        position: static !important;
        display: inline-block;
        vertical-align: middle;
        margin: 0 0 0 0.35rem !important;
        top: auto !important;
        right: auto !important;
        transform: none !important;
    }

    /* Map Issues — same total as the Missing Mapping page badge. */
    .side-nav a.map-issues-nav > .map-issues-nmap-badge {
        background-color: #a71d2a !important;
        color: #fff !important;
        font-weight: 700;
    }

    .side-nav a.inactive-listings-nav {
        padding-right: calc(var(--tz-menu-item-padding-x, 0.75rem) * 1.5) !important;
    }
    .side-nav a.inactive-listings-nav > .inactive-listings-badge {
        position: static !important;
        display: inline-block;
        vertical-align: middle;
        margin: 0 0 0 0.35rem !important;
        top: auto !important;
        right: auto !important;
        transform: none !important;
        background-color: #d97706 !important;
        color: #fff !important;
        font-weight: 700;
    }

    .side-nav a.linked-mismatch-sku-nav {
        padding-right: calc(var(--tz-menu-item-padding-x, 0.75rem) * 1.5) !important;
    }
    .side-nav a.linked-mismatch-sku-nav > .linked-mismatch-sku-badge {
        position: static !important;
        display: inline-block;
        vertical-align: middle;
        margin: 0 0 0 0.35rem !important;
        top: auto !important;
        right: auto !important;
        transform: none !important;
        background-color: #a71d2a !important;
        color: #fff !important;
        font-weight: 700;
    }

    /* Missing Listing — Missing L count (same total as /all-marketplace-master). */
    .side-nav a.missing-listing-nav > .missing-listing-badge {
        background-color: #a71d2a !important;
        color: #fff !important;
        font-weight: 700;
    }

    /* LMP Missing data — LMP M. total from analytics pages. */
    .side-nav a.lmp-missing-nav > .lmp-missing-sidebar-badge {
        background-color: #dc3545 !important;
        color: #fff !important;
        font-weight: 700;
    }

    /* price >lmp — red-triangle total from analytics pages. */
    .side-nav a.price-gt-lmp-nav > .price-gt-lmp-sidebar-badge {
        background-color: #dc3545 !important;
        color: #fff !important;
        font-weight: 700;
    }

    /* price < 80% of LMP — purple-triangle total from analytics pages. */
    .side-nav a.price-lt80-lmp-nav > .price-lt80-lmp-sidebar-badge {
        background-color: #6f42c1 !important;
        color: #fff !important;
        font-weight: 700;
    }

    /* Variations Verify Masters — sum of all channel mismatch counts. */
    .side-nav a.variations-verify-masters-nav > .variations-verify-mismatch-badge {
        background-color: #a71d2a !important;
        color: #fff !important;
        font-weight: 700;
    }

    /* Accordion affordance: arrow points down when collapsed, up when open (not right). */
    .side-nav .side-nav-item > a > .menu-arrow {
        transform: translate(-50%, -50%) rotate(90deg) !important;
    }
    .side-nav .side-nav-item > a[aria-expanded="true"] > .menu-arrow,
    .side-nav .side-nav-item.menuitem-active > a:not(.collapsed) > .menu-arrow {
        transform: translate(-50%, -50%) rotate(-90deg) !important;
    }

    /*
     * All sidebar dropdowns: expand directly under the parent (accordion below),
     * not indented/flyout to the right. Covers second/third/forth/fourth levels.
     */
    .side-nav .side-nav-second-level,
    .side-nav .side-nav-third-level,
    .side-nav .side-nav-forth-level,
    .side-nav .side-nav-fourth-level,
    .side-nav ul.amz-fbm-ad-submenu {
        padding-left: 0 !important;
        margin-left: 0 !important;
    }
    .side-nav .side-nav-second-level > li > a,
    .side-nav .side-nav-third-level > li > a,
    .side-nav .side-nav-forth-level > li > a,
    .side-nav .side-nav-fourth-level > li > a,
    .side-nav ul.amz-fbm-ad-submenu > li > a {
        padding-left: calc(var(--tz-menu-item-padding-x, 0.75rem) * 1.5) !important;
    }

    /* Condensed/hover theme flyouts open to the right — force accordion below instead. */
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item {
        position: relative;
    }
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item:hover > .collapse,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item:hover > .collapsing,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > .collapse.show,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > .collapsing {
        display: block !important;
        position: static !important;
        height: auto !important;
        transition: none !important;
    }
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item:hover > .collapse > ul,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item:hover > .collapsing > ul,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > .collapse.show > ul,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > .collapsing > ul,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item li:hover > .collapse > ul,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item li:hover > .collapsing > ul {
        display: block !important;
        position: static !important;
        left: auto !important;
        top: auto !important;
        width: 100% !important;
        box-shadow: none !important;
        padding-left: 0 !important;
        margin-left: 0 !important;
    }
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item:hover > .collapse > ul a,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > .collapse.show > ul a {
        width: 100% !important;
    }
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > .side-nav-link span,
    html[data-sidenav-size="condensed"]:not([data-layout="topnav"]) .wrapper .leftside-menu .side-nav .side-nav-item > a span {
        visibility: visible !important;
    }

    .leftside-menu .sidebar-brand-logo,
    .leftside-menu .brand-wordmark {
        display: inline-flex;
        margin: 0.5rem auto;
        max-width: 100%;
    }

    .sidebar-menu-search-wrap #searchMenuItem {
        width: 100%;
    }

    @media (min-width: 768px) {
        body.desktop-sidebar-collapsible .leftside-menu {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            height: 100vh !important;
            width: 288px !important; /* +20% of 240px */
            min-width: 288px !important;
            max-width: 288px !important;
            display: flex !important;
            flex-direction: column !important;
            margin-left: 0 !important;
            transform: translateX(calc(-100% - 12px)) !important;
            transition: transform 0.22s ease, box-shadow 0.22s ease, opacity 0.22s ease !important;
            z-index: 1055 !important; /* bring in front of page content */
            visibility: hidden !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }

        body.desktop-sidebar-collapsible.desktop-menu-open .leftside-menu {
            transform: translateX(0) !important;
            box-shadow: 8px 0 28px rgba(0, 0, 0, 0.35) !important;
            visibility: visible !important;
            opacity: 1 !important;
            pointer-events: auto !important;
        }

        body.desktop-sidebar-collapsible .content-page {
            margin-left: 0 !important;
        }

        body.desktop-sidebar-collapsible .navbar-custom {
            margin-left: 0 !important;
            width: 100% !important;
        }

        body.desktop-sidebar-collapsible .leftside-menu #leftside-menu-container {
            flex: 1 1 auto !important;
            min-height: 0 !important;
            height: auto !important;
        }

        /* Dim overlay while open; does not steal hover (pointer-events none) */
        body.desktop-sidebar-collapsible::before {
            content: "";
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.28);
            opacity: 0;
            pointer-events: none !important;
            transition: opacity 0.2s ease;
            z-index: 1050;
        }

        body.desktop-sidebar-collapsible.desktop-menu-open::before {
            opacity: 1;
        }

        /* Keep the topbar wordmark in normal flow so it never covers the menu icon */
        body.desktop-sidebar-collapsible .logo-topbar {
            display: flex !important;
            float: none;
            line-height: 1;
            padding: 0;
        }

        #sidebar-logo-hover {
            display: none !important;
        }
    }

    @media (max-width: 767.98px) {
        #sidebar-logo-hover {
            display: none !important;
        }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Prevent accidental navigation/reload from sidebar logo taps.
        document.querySelectorAll('.sidebar-logo-static').forEach(function(logoLink) {
            logoLink.addEventListener('click', function(event) {
                event.preventDefault();
            });
        });
    });
</script>


<script>
    // Flyout menu functionality disabled - submenus will use standard collapse/expand behavior
    // document.addEventListener('DOMContentLoaded', function() {
    //     const SIDEBAR_SELECTOR = '.side-nav'; // root sidebar container
    //     const ITEM_SELECTOR = '.side-nav-item'; // each menu li
    //     const SUBMENU_SELECTOR = 'ul'; // submenu inside li
    //
    //     // Create single floating container reused for all submenus
    //     const floatWrap = document.createElement('div');
    //     floatWrap.setAttribute('aria-hidden', 'true');
    //     // inline styles only — no external CSS
    //     Object.assign(floatWrap.style, {
    //         position: 'absolute',
    //         display: 'none',
    //         zIndex: 99999,
    //         minWidth: '180px',
    //         background: '#1f1f1f',
    //         padding: '6px 0',
    //         borderRadius: '6px',
    //         boxShadow: '0 6px 18px rgba(0,0,0,0.25)',
    //         overflow: 'hidden',
    //         maxHeight: '80vh',
    //         overflowY: 'auto',
    //         transition: 'opacity 160ms ease',
    //         opacity: '0'
    //     });
    //     document.body.appendChild(floatWrap);
    //
    //     let hideTimer = null;
    //     let currentOwner = null; // li that owns current flyout
    //
    //     // Helper: copy submenu (<ul>) into floatWrap
    //     function showFlyoutFor(ownerLi) {
    //         const submenu = ownerLi.querySelector(SUBMENU_SELECTOR);
    //         if (!submenu) return;
    //
    //         // clone so original remains untouched
    //         const clone = submenu.cloneNode(true);
    //
    //         // normalize links in clone to display as blocks with padding via inline styles
    //         Array.from(clone.querySelectorAll('a')).forEach(a => {
    //             Object.assign(a.style, {
    //                 display: 'block',
    //                 padding: '8px 14px',
    //                 color: '#fff',
    //                 textDecoration: 'none',
    //                 whiteSpace: 'nowrap'
    //             });
    //             // small hover effect using mouse events (inline styles)
    //             a.addEventListener('mouseenter', () => a.style.background = '#333');
    //             a.addEventListener('mouseleave', () => a.style.background = 'transparent');
    //         });
    //
    //         // clear and append
    //         floatWrap.innerHTML = '';
    //         floatWrap.appendChild(clone);
    //
    //         // compute position: to the right of the owner li (or left if insufficient space)
    //         const ownerRect = ownerLi.getBoundingClientRect();
    //         const bodyRect = document.body.getBoundingClientRect();
    //         const scrollY = window.scrollY || window.pageYOffset;
    //         const floatWidth = Math.max(180, Math.min(320, ownerRect.width * 1.25)); // reasonable width
    //         floatWrap.style.minWidth = floatWidth + 'px';
    //
    //         const desiredLeft = Math.round(ownerRect.right + 6 + window.scrollX); // 6px gap
    //         const viewportRight = window.innerWidth;
    //         let left = desiredLeft;
    //         // if not enough space on right, show to left of owner
    //         if (desiredLeft + floatWidth > viewportRight - 8) {
    //             left = Math.round(ownerRect.left - floatWidth - 6 + window.scrollX);
    //             if (left < 8) left = 8;
    //         }
    //
    //         // top: align top of owner; but keep within viewport (with some margin)
    //         let top = Math.round(ownerRect.top + scrollY);
    //         const maxTop = (window.innerHeight + scrollY) - (floatWrap.offsetHeight || 300) - 10;
    //         if (top > maxTop) top = Math.max(8 + scrollY, maxTop);
    //
    //         Object.assign(floatWrap.style, {
    //             left: left + 'px',
    //             top: top + 'px',
    //             display: 'block'
    //         });
    //
    //         // force reflow then fade in
    //         requestAnimationFrame(() => {
    //             floatWrap.style.opacity = '1';
    //         });
    //
    //         currentOwner = ownerLi;
    //     }
    //
    //     function hideFlyoutImmediate() {
    //         floatWrap.style.opacity = '0';
    //         // hide after transition time
    //         setTimeout(() => {
    //             floatWrap.style.display = 'none';
    //             floatWrap.innerHTML = '';
    //         }, 180);
    //         currentOwner = null;
    //     }
    //
    //     // attach listeners to all side-nav-item elements that include a submenu UL
    //     const sidebar = document.querySelector(SIDEBAR_SELECTOR) || document.body;
    //     const items = sidebar.querySelectorAll(ITEM_SELECTOR);
    //
    //     items.forEach(li => {
    //         const submenu = li.querySelector(SUBMENU_SELECTOR);
    //         if (!submenu) return; // skip items without submenu
    //
    //         // show on mouseenter of LI or its link
    //         li.addEventListener('mouseenter', (ev) => {
    //             if (hideTimer) {
    //                 clearTimeout(hideTimer);
    //                 hideTimer = null;
    //             }
    //             showFlyoutFor(li);
    //         });
    //
    //         // start hide timer on mouseleave (so user can move into flyout without it vanishing)
    //         li.addEventListener('mouseleave', () => {
    //             if (hideTimer) clearTimeout(hideTimer);
    //             hideTimer = setTimeout(() => {
    //                 // only hide if mouse not inside floatWrap
    //                 if (!floatWrap.matches(':hover')) hideFlyoutImmediate();
    //             }, 160);
    //         });
    //     });
    //
    //     // keep flyout visible while hovering over it, hide when leaving
    //     floatWrap.addEventListener('mouseenter', () => {
    //         if (hideTimer) {
    //             clearTimeout(hideTimer);
    //             hideTimer = null;
    //         }
    //     });
    //     floatWrap.addEventListener('mouseleave', () => {
    //         if (hideTimer) clearTimeout(hideTimer);
    //         hideTimer = setTimeout(() => hideFlyoutImmediate(), 160);
    //     });
    //
    //     // Close on ESC key
    //     document.addEventListener('keydown', (e) => {
    //         if (e.key === 'Escape') hideFlyoutImmediate();
    //     });
    //
    //     // Recompute position on resize/scroll if visible
    //     window.addEventListener('resize', () => {
    //         if (currentOwner) showFlyoutFor(currentOwner);
    //     });
    //     window.addEventListener('scroll', () => {
    //         if (currentOwner) showFlyoutFor(currentOwner);
    //     });
    // });
</script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        function applySidebarTargetBlank(root) {
            if (!root) {
                return;
            }
            root.querySelectorAll('a[href]').forEach(function(a) {
                if (a.getAttribute('data-bs-toggle') === 'collapse') {
                    return;
                }
                var h = (a.getAttribute('href') || '').trim();
                if (!h || h === '#' || /^javascript:/i.test(h)) {
                    return;
                }
                if (h.charAt(0) === '#') {
                    return;
                }
                a.setAttribute('target', '_blank');
                a.setAttribute('rel', 'noopener noreferrer');
            });
        }
        applySidebarTargetBlank(document.getElementById('leftside-menu-container'));
    });
</script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        var body = document.body;
        var html = document.documentElement;
        var sidebar = document.querySelector('.leftside-menu');
        var toggleBtn = document.querySelector('.button-toggle-menu');

        if (!body || !html || !sidebar || !toggleBtn) {
            return;
        }

        if (!sidebar.id) {
            sidebar.id = 'main-leftside-menu';
        }

        toggleBtn.setAttribute('aria-controls', sidebar.id);
        toggleBtn.setAttribute('aria-expanded', 'false');

        var isDesktop = function() {
            return window.innerWidth >= 768;
        };

        var hideTimer = null;
        var HOVER_HIDE_DELAY_MS = 220;

        var closeDesktopSidebar = function() {
            body.classList.remove('desktop-menu-open');
            html.classList.remove('sidebar-enable');
            toggleBtn.setAttribute('aria-expanded', 'false');
        };

        var openDesktopSidebar = function() {
            // Keep sidebar in expanded theme mode so text labels are visible.
            html.setAttribute('data-sidenav-size', 'full');
            body.classList.add('desktop-menu-open');
            html.classList.add('sidebar-enable');
            toggleBtn.setAttribute('aria-expanded', 'true');
        };

        var cancelHide = function() {
            if (hideTimer) {
                clearTimeout(hideTimer);
                hideTimer = null;
            }
        };

        // Don't auto-hide while the user is typing in the sidebar quick search.
        var searchInput = document.getElementById('searchMenuItem');
        var isSearching = function() {
            return !!searchInput && document.activeElement === searchInput;
        };

        var scheduleHide = function() {
            cancelHide();
            hideTimer = setTimeout(function() {
                if (isSearching()) {
                    return;
                }
                if (isDesktop()) {
                    closeDesktopSidebar();
                }
            }, HOVER_HIDE_DELAY_MS);
        };

        var showOnHover = function() {
            if (!isDesktop()) {
                return;
            }
            cancelHide();
            openDesktopSidebar();
        };

        // Use the in-flow topbar logo (never overlay the hamburger)
        var logoHover = document.querySelector('.logo-topbar');
        var existingOverlay = document.getElementById('sidebar-logo-hover');
        if (existingOverlay && existingOverlay.parentNode) {
            existingOverlay.parentNode.removeChild(existingOverlay);
        }

        body.classList.add('desktop-sidebar-collapsible');
        html.setAttribute('data-sidenav-size', 'full');
        closeDesktopSidebar();

        if (logoHover) {
            logoHover.addEventListener('mouseenter', showOnHover);
            logoHover.addEventListener('mouseleave', function() {
                if (!isDesktop()) return;
                scheduleHide();
            });
        }
        toggleBtn.addEventListener('mouseenter', showOnHover);
        toggleBtn.addEventListener('mouseleave', function() {
            if (!isDesktop()) return;
            scheduleHide();
        });

        // Keep open while interacting with the menu; autohide on leave
        sidebar.addEventListener('mouseenter', function() {
            if (!isDesktop()) return;
            cancelHide();
        });
        sidebar.addEventListener('mouseleave', function() {
            if (!isDesktop()) return;
            scheduleHide();
        });

        // Click toggle still works (pin open / close) on desktop
        toggleBtn.addEventListener('click', function(event) {
            if (!isDesktop()) {
                return;
            }

            event.preventDefault();
            event.stopImmediatePropagation();
            cancelHide();

            if (body.classList.contains('desktop-menu-open')) {
                closeDesktopSidebar();
            } else {
                openDesktopSidebar();
            }
        }, true);

        if (searchInput) {
            searchInput.addEventListener('focus', cancelHide);
            // When the user leaves the search box and the mouse is outside, hide as usual.
            searchInput.addEventListener('blur', function() {
                if (!isDesktop()) return;
                if (!sidebar.matches(':hover')) {
                    scheduleHide();
                }
            });
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && body.classList.contains('desktop-menu-open')) {
                cancelHide();
                closeDesktopSidebar();
            }
        });

        window.addEventListener('resize', function() {
            cancelHide();
            if (!isDesktop()) {
                closeDesktopSidebar();
            }
        });
    });
</script>

<script>
    // Red count in the sidebar: categories with fewer than 13 suppliers (MFR Category - Supplier page).
    (function() {
        window.setMfrLowBadge = function(count) {
            document.querySelectorAll('[data-mfr-low-badge]').forEach(function(el) {
                el.textContent = count;
                el.style.display = count > 0 ? '' : 'none';
            });
        };
        if (!document.querySelector('[data-mfr-low-badge]')) return;
        fetch(@json(route('mfr.category.supplier.low-count')), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function(res) { return res.ok ? res.json() : null; })
            .then(function(json) { if (json && typeof json.count === 'number') window.setMfrLowBadge(json.count); })
            .catch(function() {});
    })();
</script>
