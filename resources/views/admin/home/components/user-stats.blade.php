@php /** @var \App\DTO\DashboardStats $stat */ @endphp

<h2 class="dash-heading">User Stats</h2>
    
<div class="row row-cards mb-4">

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.users.index') }}">
            <x-admin.widget.simple-stat icon='ti ti-users' title='Total Users' :value="$stat->totalUsers" />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.users.index', ['filter_status' => true]) }}">
            <x-admin.widget.simple-stat icon='ti ti-user-check' title='Active Users'
            :value="$stat->totalActiveUsers" />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.users.index', ['filter_logged_in' => true]) }}">
            <x-admin.widget.simple-stat icon='ti ti-login' title='Logged In Users' :value="$stat->totalLoggedInUsers" />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.users.index', ['filter_role' => config('settings.sales_role_id'), 'filter_status' => 1]) }}">
            <x-admin.widget.simple-stat icon='ti ti-report-money' title='Sales Users' :value="$stat->totalSalesUsers" />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.users.index', ['filter_role' => config('settings.drafting_role_id'), 'filter_status' => 1]) }}">
            <x-admin.widget.simple-stat icon='ti ti-mail' title='Drafting Users' :value="$stat->totalDraftingUsers" />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.users.index', ['filter_role' => config('settings.service_role_id'), 'filter_status' => 1]) }}">
            <x-admin.widget.simple-stat icon='ti ti-phone' title='Service Users' :value="$stat->totalServiceUsers" />
        </a>
    </div>

</div>
