@use(App\Constants\Permission)

@extends('admin.layouts.app', [
    'pageTitle' => 'Dashboard',
])

@push('script')
    <script>
        var dashboardUrl = "{{ route('admin.home') }}";

        var DASHBOARD = {
            salesUsers: @js($salesUsers),
            draftingUsers: @js($draftingUsers),
            ajax: async function(query, otherData) {
                let resData = null;
                await runAjax({
                    url: dashboardUrl,
                    method: 'GET',
                    data: { ...otherData, query },
                    success: function(res) {
                        resData = res?.data;
                    }
                });
                return resData;
            }
        };
    </script>
@endpush

@include('admin.layouts.components.select2')
@include('admin.layouts.components.apex-charts')

@section('content')

    @can(Permission::DASHBOARD_SCAM_STATS)
        @include('admin.home.components.scam-stats')
    @endcan

    @canany([Permission::DASHBOARD_TOTAL_SCAMS_CHART, Permission::DASHBOARD_SCAMS_BY_SOURCE_CHART])
        <div class="row row-cards mb-4">
            @can(Permission::DASHBOARD_TOTAL_SCAMS_CHART)
                <div class="col-lg">
                    @include('admin.home.components.scam-count')
                </div>
            @endcan

            @can(Permission::DASHBOARD_SCAMS_BY_SOURCE_CHART)
                <div class="col-lg-4">
                    @include('admin.home.components.scams-by-source')
                </div>
            @endcan
        </div>
    @endcanany

    @canany([Permission::DASHBOARD_RECENT_SCAMS, Permission::DASHBOARD_CUSTOMERS_BY_REGION_CHART])
        <div class="row row-cards mb-4">
            @can(Permission::DASHBOARD_RECENT_SCAMS)
                <div class="col-lg">
                    @include('admin.home.components.recent-scams')
                </div>
            @endcan

            @can(Permission::DASHBOARD_CUSTOMERS_BY_REGION_CHART)
                <div class="col-lg-4">
                    @include('admin.home.components.customers-by-region')
                </div>
            @endcan
        </div>
    @endcanany

    @can(Permission::DASHBOARD_USER_STATS)
        @include('admin.home.components.user-stats')
    @endcan

    @canany([Permission::DASHBOARD_SALES_STATUS_STATS, Permission::DASHBOARD_DRAFTING_STATUS_STATS])
        <div class="row row-cards mb-4">
            @can(Permission::DASHBOARD_SALES_STATUS_STATS)
                <div class="col-xl-6">
                    @include('admin.home.components.user-scam-report', [
                        'type' => 'sales',
                        'users' => $salesUsers,
                    ])
                </div>
            @endcan

            @can(Permission::DASHBOARD_DRAFTING_STATUS_STATS)
                <div class="col-xl-6">
                    @include('admin.home.components.user-scam-report', [
                        'type' => 'drafting',
                        'users' => $draftingUsers,
                    ])
                </div>
            @endcan
        </div>
    @endcanany

    @include('admin.home.components.sales-user-target')

@endsection
