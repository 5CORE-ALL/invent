<style>
    .sm-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 0.4rem 0.5rem; margin-bottom: 0.75rem; }
    .sm-filters > div { flex: 1 1 110px; min-width: 0; }
    .sm-filters > .sm-f-date { flex: 1 1 128px; }
    .sm-filters > .sm-f-search { flex: 1.5 1 150px; }
    .sm-filters > .sm-f-apply { flex: 0 0 auto; }
    .sm-filters .form-label { font-size: 0.72rem; font-weight: 600; margin-bottom: 0.1rem; color: #475569; white-space: nowrap; }
</style>
<form method="get" class="sm-filters">
    <div class="sm-f-date">
        <label class="form-label">From</label>
        <input type="date" name="start" value="{{ $start->toDateString() }}" class="form-control form-control-sm">
    </div>
    <div class="sm-f-date">
        <label class="form-label">To</label>
        <input type="date" name="end" value="{{ $end->toDateString() }}" class="form-control form-control-sm">
    </div>
    <div>
        <label class="form-label">Range</label>
        <select name="preset" class="form-select form-select-sm">
            <option value="">Custom</option>
            @foreach (['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'] as $value => $label)
                <option value="{{ $value }}" @selected(($preset ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label">Platform</label>
        <select name="platform" class="form-select form-select-sm">
            <option value="">All platforms</option>
            @foreach ($platforms as $platform)
                <option value="{{ $platform }}" @selected(($filters['platform'] ?? '') === $platform)>{{ ucfirst($platform) }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label">Account</label>
        <select name="account_id" class="form-select form-select-sm">
            <option value="">All accounts</option>
            @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected((int) ($filters['account_id'] ?? 0) === $account->id)>{{ $account->account_name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label">Content type</label>
        <select name="content_type" class="form-select form-select-sm">
            <option value="">All types</option>
            @foreach (['post' => 'Post', 'video' => 'Video', 'story' => 'Story'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['content_type'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="form-label">Executive</label>
        <select name="user_id" class="form-select form-select-sm">
            <option value="">All executives</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected((int) ($filters['user_id'] ?? 0) === $user->id)>{{ $user->name }}</option>
            @endforeach
        </select>
    </div>
    @if (!empty($search))
        <div class="sm-f-search">
            <label class="form-label">Search</label>
            <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Caption or title">
        </div>
    @endif
    <div class="sm-f-apply">
        <button class="btn btn-primary btn-sm px-3" type="submit">Apply</button>
    </div>
</form>
