@use(App\Constants\Permission)
@use(App\Enums\PreferenceKey)

@php $verticalMenu = auth()->user()->preferencesMap->get(PreferenceKey::MENU_LAYOUT->value, 'vertical') === 'vertical'; @endphp

<header
    class="navbar navbar-expand-md {{ $verticalMenu ? 'd-none d-lg-flex d-print-none' : 'd-flex d-lg-none' }}">
    <div class="container-xl">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbar-menu"
            aria-controls="navbar-menu" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="navbar-brand navbar-brand-autodark">
            <a href="{{ route('admin.home') }}" class="mt-2">
                {{ config('settings.brand_name') }}
            </a>
        </div>
        @if ($verticalMenu)
            <h2 class="topbar-title">{{ $pageTitle ?? 'Dashboard' }}</h2>
        @endif
        <div class="navbar-nav flex-row align-items-center order-md-last">
            @canany([Permission::NOTIFICATION_LIST->value, Permission::NOTIFICATION_LIST_SELF->value])
                @include('admin.layouts.components.notifications')
            @endcanany

            @include('admin.layouts.components.theme-toggle', ['class' => $verticalMenu ? '' : 'me-3'])

            {{-- With the side menu, the profile sits at its foot --}}
            @unless ($verticalMenu)
                @include('admin.layouts.components.profile-dropdown')
            @endunless

        </div>
        <div class="collapse navbar-collapse" id="navbar-menu">
            <div>
                {{-- <form action="./" method="get" autocomplete="off" novalidate="">
                    <div class="input-icon">
                        <span class="input-icon-addon">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" class="icon">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                                <path d="M10 10m-7 0a7 7 0 1 0 14 0a7 7 0 1 0 -14 0"></path>
                                <path d="M21 21l-6 -6"></path>
                            </svg>
                        </span>
                        <input type="text" value="" class="form-control" placeholder="Search…"
                            aria-label="Search in website">
                    </div>
                </form> --}}
            </div>
        </div>
    </div>
</header>
