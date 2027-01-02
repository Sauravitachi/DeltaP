@php /** @var \App\DTO\DashboardStats $stat */ @endphp

@php $todayString = today()->toDateTimeString() @endphp

<h2 class="dash-heading">Case Stats</h2>

<div class="row row-cards mb-4">
    
    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.scams.index') }}">
            <x-admin.widget.simple-stat :value="$stat->totalScams" icon='ti ti-asterisk' title="Total Cases" lead />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.scams.index', ['sales_assignee_id' => -1, 'exclude_sales_assignee_id' => true]) }}">
            <x-admin.widget.simple-stat :value="$stat->totalSalesAssignedScams" icon='ti ti-report-money' title="Total Sales Assigned Cases" />
        </a>
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.scams.index', ['drafting_assignee_id' => -1, 'exclude_drafting_assignee_id' => true]) }}">
            <x-admin.widget.simple-stat :value="$stat->totalDraftingAssignedScams" icon='ti ti-pencil-check' title="Total Drafting Assigned Cases" />
        </a>     
    </div>



    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.scams.index', ['created_at' => $todayString]) }}">
            <x-admin.widget.simple-stat :value="$stat->todaysScams" icon='ti ti-square-asterisk' title="Today's Cases" />
        </a>     
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.scams.index', ['sales_assignee_id' => -1, 'exclude_sales_assignee_id' => true, 'sales_assigned_at' => $todayString]) }}">
            <x-admin.widget.simple-stat :value="$stat->todaysSalesAssignedScams" icon='ti ti-select' title="Today's Sales Assigned Cases" />
        </a>     
    </div>

    <div class="col-xxl-2 col-md-4 col-6">
        <a href="{{ route('admin.scams.index', ['drafting_assignee_id' => -1, 'exclude_drafting_assignee_id' => true, 'drafting_assigned_at' => $todayString]) }}">
            <x-admin.widget.simple-stat :value="$stat->todaysDraftingAssignedScams" icon='ti ti-pencil' title="Today's Drafting Assigned Cases" />
        </a>     
    </div>
    
</div>
