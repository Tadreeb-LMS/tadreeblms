
@extends('backend.layouts.app')

@section('title', 'View User Group | ' . app_name())

@section('content')

<div>
    <div class="pb-3">
        <h4>View User Group</h4>
    </div>

    <div class="card">
        <div class="card-body">

            <div class="row mb-2">
                <div class="col-md-12">

                    <table class="table table-bordered table-striped">

                        <tr>
                            <th style="width: 40%;">Title</th>
                            <td>{{ $page->title }}</td>
                        </tr>

                        <tr>
                            <th>Slug</th>
                            <td>{{ $page->slug }}</td>
                        </tr>

                        <tr>
                            <th>Status</th>
                            <td>
                                @if((int) $page->published === 1)
                                    <span class="badge badge-success">Published</span>
                                @else
                                    <span class="badge badge-secondary">Draft</span>
                                @endif
                            </td>
                        </tr>

                        <tr>
                            <th>Created On</th>
                            <td>
                                {{ $page->created_at
                                    ? $page->created_at->format('d M Y, h:i A')
                                    : '-' }}
                            </td>
                        </tr>

                    </table>

                </div>
            </div>

            <a href="{{ route('admin.department.index') }}"
               class="cancel-btn">
                Back to list
            </a>

        </div>
    </div>
</div>

@endsection
