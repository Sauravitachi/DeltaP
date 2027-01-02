<div class="card h-100">
    <div class="card-body">
        <h3 class="card-title">Customers By Region</h3>
        <div class="ratio ratio-21x9">
            <div>
                <div id="map-world" class="w-100 h-100"></div>
            </div>
        </div>
    </div>
</div>

@push('script')

    <script src="{{ asset('assets/theme/libs/jsvectormap/dist/js/jsvectormap.min.js') }}" ></script>
    <script src="{{ asset('assets/theme/libs/jsvectormap/dist/maps/world.js') }}" ></script>
    <script src="{{ asset('assets/theme/libs/jsvectormap/dist/maps/world-merc.js') }}" ></script>

    <script>
        document.addEventListener("DOMContentLoaded", async function () {

            $('#map-world').html(Loader.centerSpinnerLoader('Loading map'));
            let values = await DASHBOARD.ajax('customers-by-region');
            $('#map-world').empty();

            values = Object.fromEntries(
                Object.entries(values).map(([key, value]) => [key.toUpperCase(), value])
            );


            // Low counts sit nearest the card colour, high counts stand out, in either theme
            const drawMap = () => new jsVectorMap({
                selector: "#map-world",
                map: "world",
                backgroundColor: "transparent",
                regionStyle: {
                    initial: {
                        fill: "var(--tblr-bg-surface-secondary)",
                        stroke: "var(--tblr-border-color)",
                        strokeWidth: 1,
                    },
                },
                zoomOnScroll: false,
                zoomButtons: false,
                // -------- Series --------
                visualizeData: {
                    scale: document.body.dataset.bsTheme === "dark" ? ["#1e4a8a", "#7db4ff"] : ["#8fbcf7", "#0e479d"],
                    values: values,
                },
                onRegionTooltipShow: function (event, tooltip, code) {
                    const value = values[code] ?? "No data";
                    tooltip.text(`${tooltip.text()} — ${value} customers`);
                },
            });

            let map = drawMap();
            let redrawTimer;

            // The library keeps its old zoom when resized, so the map is drawn afresh
            const redraw = () => {
                clearTimeout(redrawTimer);
                redrawTimer = setTimeout(() => {
                    map.destroy();
                    $("#map-world").empty();
                    map = drawMap();
                }, 150);
            };

            window.addEventListener("resize", redraw);
            document.addEventListener("panel:theme", redraw);
        });
        
    </script>

@endpush