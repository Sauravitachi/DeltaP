<div class="card h-100">
    <div class="card-body">
        <h3 class="card-title">Cases by source</h3>
        <div id="scams-by-source" style="min-height: 220px;"></div>
    </div>
</div>

@push('script')
    <script>
        document.addEventListener("DOMContentLoaded", async function() {

            const $list = $('#scams-by-source');
            const scamsIndexUrl = @js(route('admin.scams.index', ['scam_source' => '_source_id_']));

            $list.html(Loader.centerSpinnerLoader('Loading sources'));
            const data = await DASHBOARD.ajax('scams-by-source') ?? [];
            $list.empty();

            if (!data.length) {
                $list.append($('<p class="text-secondary mb-0">').text('No cases with a source yet.'));
                return;
            }

            const topSources = data.sort((a, b) => b.count - a.count).slice(0, 6);
            const highest = topSources[0].count;

            // Bars are measured against the busiest source
            topSources.forEach(source => {
                $('<a class="source-row">')
                    .attr('href', scamsIndexUrl.replace('_source_id_', source.id))
                    .append($('<span class="text-truncate">').text(source.title).attr('title', source.title))
                    .append($('<span class="source-bar">').append($('<span>').css('width', `${source.count / highest * 100}%`)))
                    .append($('<span class="source-count">').text(source.count))
                    .appendTo($list);
            });
        });
    </script>
@endpush
