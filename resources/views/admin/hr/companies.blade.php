@use(Diglactic\Breadcrumbs\Breadcrumbs)

@extends('admin.layouts.app', [
    'pageTitle' => 'Companies',
    'breadcrumbs' => Breadcrumbs::render('admin.hr', 'Companies'),
])

@section('content')
    @include('admin.hr._errors')
    <div class="row g-3">
        <div class="col-lg-4">
            <form class="card" method="POST" action="{{ route('admin.hr.companies.store') }}">
                @csrf
                <div class="card-header"><h3 class="card-title">Add a company</h3></div>
                <div class="card-body">
                    <x-admin.input name="name" label="Name" maxlength="150" required />
                    <x-admin.input name="timezone" label="Time zone" value="Asia/Kolkata" required />
                </div>
                <div class="card-footer text-end"><button class="btn btn-primary">Add company</button></div>
            </form>
        </div>
        <div class="col-lg-8">
            <div class="card">
                <div class="list-group list-group-flush">
                    @forelse ($companies as $company)
                        <div class="list-group-item d-flex flex-wrap gap-2 align-items-center">
                            <form method="POST" action="{{ route('admin.hr.companies.update', $company) }}" class="d-flex flex-wrap gap-2 flex-fill">
                                @csrf
                                @method('PUT')
                                <input class="form-control w-auto flex-fill" name="name" value="{{ $company->name }}" maxlength="150" required aria-label="Name">
                                <input class="form-control w-auto" name="timezone" value="{{ $company->timezone }}" required aria-label="Time zone">
                                <button class="btn">Save</button>
                            </form>
                            @if ($company->id === $currentId)
                                <span class="badge bg-green-lt">Working here</span>
                            @else
                                <form method="POST" action="{{ route('admin.hr.companies.switch', $company) }}">
                                    @csrf
                                    <button class="btn btn-primary">Switch to this</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No companies yet. Add your first one to start using HRMS.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
