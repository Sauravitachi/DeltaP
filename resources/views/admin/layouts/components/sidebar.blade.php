<aside class="navbar navbar-vertical navbar-expand-lg">
    <div class="container-fluid">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu"
            aria-controls="sidebar-menu" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="navbar-brand navbar-brand-autodark">
            <a href="{{ route('admin.home') }}">
                <span class="brand-mark" aria-hidden="true"><i class="ti ti-triangle"></i></span>
                {{ config('settings.brand_name') }}
            </a>
        </div>
        <div class="navbar-nav flex-row d-lg-none">
            @include('admin.layouts.components.theme-toggle', ['class' => 'me-2'])
            @include('admin.layouts.components.profile-dropdown')
        </div>
        <div class="collapse navbar-collapse" id="sidebar-menu">
            <ul class="navbar-nav pt-lg-3">

                @foreach (\App\View\Builders\AdminSidebar::menu(user: Auth::user())->get() as $m)
                    <li class="nav-item mt-1 {{ $m->hasSubmenu ? 'dropdown' : '' }}" data-url="{{ $m->url }}">
                        <a class="nav-link {{ $m->hasSubmenu ? 'dropdown-toggle' : '' }}" href="{{ $m->url }}"
                            @if ($m->hasSubmenu) data-bs-toggle="dropdown"
                                        data-bs-auto-close="false" role="button" aria-expanded="false" @endif>
                            <span class="nav-link-icon d-md-none d-lg-inline-block">
                                <i class="{{ $m->icon ?? '' }} h2"></i>
                            </span>
                            <span class="nav-link-title">
                                {{ $m->title }}
                            </span>
                        </a>

                        @if ($m->hasSubmenu)
                            <div class="dropdown-menu sidebar-menu">
                                <div class="dropdown-menu-columns">
                                    <div class="dropdown-menu-column">
                                        @foreach ($m->submenu as $sm)
                                            <a class="dropdown-item" href="{{ $sm->url }}">
                                                {{ $sm->title }}
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif
                    </li>
                @endforeach

            </ul>
        </div>
        <div class="sidebar-user">
            @include('admin.layouts.components.profile-dropdown', ['inSidebar' => true])
        </div>
    </div>
</aside>
