<div class="card h-100">
    <div class="card-body">
        <div class="d-flex align-items-center justify-content-between gap-3">
            <h3 class="card-title mb-0">Cases Overview</h3>
            <x-admin.select class="select2" id="case-count-date-select" :options="[10 => 'Last 10 Days', 30 => 'Last 30 Days', 90 => 'Last 90 Days']" selected="30" />
        </div>
        <div id="scam-count-chart-container" style="height: 300px;">

        </div>
    </div>
</div>
<div style="display: none;" id="scam-count-chart-container-template">
    <div class="d-flex align-items-baseline">
        <div class="stat-value main-count"></div>
    </div>
    <div id="scam-count-chart" class="mt-2" role="img" aria-label="Cases created per day"></div>
</div>
@push('script')
<script>

    var SCAM_COUNT_CHART = {

        register: function() {

            SCAM_COUNT_CHART.$container = $('#scam-count-chart-container');
            SCAM_COUNT_CHART.$select = $('#case-count-date-select');

            SCAM_COUNT_CHART.$select.on('change', function() {
                SCAM_COUNT_CHART.render();
            }).trigger('change');
        },

        render: async function() {

            const lastXDays = SCAM_COUNT_CHART.$select.val();
    
            const containerHtml = $('#scam-count-chart-container-template').html();
            
            SCAM_COUNT_CHART.$container.css('height', '300px');
            SCAM_COUNT_CHART.$container.html(Loader.centerSpinnerLoader('Loading chart'));

            let data = await DASHBOARD.ajax('case-chart', { last_x_days: lastXDays });

            SCAM_COUNT_CHART.$container.html(containerHtml);
            SCAM_COUNT_CHART.$container.css('height', '');


            SCAM_COUNT_CHART.$container.find('.main-count').html(data.count);

            // $select = $('#case-count-date-select');
            
            // initSelect2($select);

            // $select.val(lastXDays).trigger('change');

            // $select.off().on('change', function() {
            //     SCAM_COUNT_CHART.render();
            // });
        
            const labels = data.chart_data.map(item => item.date);
            const seriesData = data.chart_data.map(item => item.count);

            window.ApexCharts &&
                new ApexCharts(document.getElementById("scam-count-chart"), {
                chart: {
                    type: "bar",
                    fontFamily: "inherit",
                    height: 260,
                    toolbar: { show: false },
                    zoom: { enabled: false },
                    animations: {
                    enabled: false,
                    },
                },
                plotOptions: {
                    bar: {
                        columnWidth: lastXDays > 10 ? "70%" : "24px",
                        borderRadius: lastXDays > 30 ? 1 : 4,
                        borderRadiusApplication: "end",
                    },
                },
                dataLabels: {
                    enabled: false,
                },
                fill: {
                    type: "solid",
                    opacity: 1,
                },
                series: [
                    {
                    name: "Cases",
                    data: seriesData,
                    },
                ],
                tooltip: {
                    theme: "dark",
                    y: {
                        formatter: function(value) {
                            return Math.round(value);
                        }
                    }
                },
                grid: {
                    strokeDashArray: 0,
                },
                xaxis: {
                    labels: {
                    padding: 0,
                    },
                    tooltip: {
                    enabled: false,
                    },
                    axisBorder: {
                    show: false,
                    },
                    type: "datetime",
                },
                yaxis: {
                    min: 0,
                    forceNiceScale: true,
                    labels: {
                    formatter: (value) => Math.round(value),
                    padding: 4,
                    },
                },
                labels: labels,
                colors: [tabler.getColor("primary")],
                legend: {
                    show: false,
                },
            }).render();

        }


    };

    $(document).ready(function() {
        SCAM_COUNT_CHART.register();
    });
</script>
@endpush
