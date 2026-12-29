@inject('request', 'Illuminate\Http\Request')
@extends('backend.layouts.app')
@section('title', __('labels.backend.lessons.title') . ' | ' . app_name())

@push('after-styles')
    <style>
        .select2-container--default .select2-selection--single {
            border: 1px solid #ccc !important;
            border-radius: 5px !important;
        }

        .select2-container .select2-selection--single {
            box-sizing: border-box;
            cursor: pointer;
            display: block;
            height: 34px;
            user-select: none;
            -webkit-user-select: none;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #444;
            line-height: 30px;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 26px;
            position: absolute;
            top: 4px;
            right: 1px;
            width: 20px;
        }

        .dropdown-item {
            border-bottom: none;
        }

        table.dataTable td {
            overflow: visible;
            position: relative;
        }
    </style>
@endpush

@section('content')

<div class="pb-3 d-flex justify-content-between align-items-center">
    <h4>@lang('labels.backend.lessons.title')</h4>
    @can('lesson_create')
        <a href="{{ route('admin.lessons.create') }}@if(request('course_id')){{ '?course_id=' . request('course_id') }}@endif"
            class="btn add-btn">@lang('strings.backend.general.app_add_new')</a>
    @endcan
</div>

<div class="card">
    <div class="card-body">

        <div class="row align-items-end mb-3">
            <div class="col-12 col-lg-4 form-group mb-0">
                <label for="course_id" class="control-label">
                    {{ trans('labels.backend.lessons.fields.course') }}
                </label>
                <div class="custom-select-wrapper">
                    <select id="course_id" name="course_id" class="form-control custom-select-box select2">
                        <option value="">{{ __('course_pages.admin_lessons_index.select_course') }}</option>
                        @foreach($courses as $course)
                            <option value="{{ $course->id }}" {{ request('course_id') == $course->id ? 'selected' : '' }}>
                                {{ $course->title }}
                            </option>
                        @endforeach
                    </select>
                    <span class="custom-select-icon">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </div>
            </div>

            <div class="col-12 col-lg-3 form-group mb-0">
                <label for="status_filter" class="control-label">{{ __('Published Status') }}</label>
                <div class="custom-select-wrapper">
                    <select id="status_filter" class="form-control custom-select-box select2">
                        <option value="">{{ __('All') }}</option>
                        <option value="published" {{ request('status') === 'published' ? 'selected' : '' }}>
                            {{ __('Published') }}
                        </option>
                        <option value="unpublished" {{ request('status') === 'unpublished' ? 'selected' : '' }}>
                            {{ __('Unpublished') }}
                        </option>
                    </select>
                    <span class="custom-select-icon">
                        <i class="fa fa-chevron-down"></i>
                    </span>
                </div>
            </div>

            <div class="col-12 col-lg-2 form-group mb-0">
                <a href="{{ route('admin.lessons.index') }}"
                    class="btn btn-secondary btn-block">{{ __('Reset Filters') }}</a>
            </div>
        </div>

        <div class="d-block">
            <ul class="list-inline">
                <li class="list-inline-item">
                    <a href="{{ route('admin.lessons.index') }}"
                        style="{{ request('show_deleted') == 1 ? '' : 'font-weight: 700' }}">
                        {{ trans('labels.general.all') }}
                    </a>
                </li>
                |
                <li class="list-inline-item">
                    <a href="{{ trashUrl(request()) }}"
                        style="{{ request('show_deleted') == 1 ? 'font-weight: 700' : '' }}">
                        {{ trans('labels.general.trash') }}
                    </a>
                </li>
            </ul>
        </div>
        @can('lesson_edit')
        @if(request('show_deleted') != 1)
            <div id="lesson-bulk-toolbar"
                class="mb-3 align-items-center"
                style="display:none; gap:10px;">

                <strong>
                    Selected: <span id="selected-lesson-count">0</span> Lessons
                </strong>

                <div class="dropdown">
                    <button class="btn btn-primary btn-sm dropdown-toggle"
                            type="button"
                            data-toggle="dropdown">
                        Bulk Actions
                    </button>

                    <div class="dropdown-menu">
                        <a class="dropdown-item" href="#" id="bulk-edit-lessons">
                            Bulk Edit
                        </a>

                        <a class="dropdown-item" href="#" id="bulk-publish-lessons">
                            Publish
                        </a>

                        <a class="dropdown-item" href="#" id="bulk-unpublish-lessons">
                            Unpublish
                        </a>

                        @can('lesson_delete')
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item text-danger" href="#" id="bulk-delete-lessons">
                                Delete Selected
                            </a>
                        @endcan
                    </div>
                </div>
            </div>
        @endif
        @endcan
        <div class="table-responsive">
            <table id="myTable"
                class="table table-striped custom-teacher-table @can('lesson_delete') @if(request('show_deleted') != 1) dt-select @endif @endcan">
                <thead>
                    <tr>
                        @can('lesson_delete')
                            @if(request('show_deleted') != 1)
                                <th style="text-align:center;"><input class="mass" type="checkbox" id="select-all" /></th>
                            @endif
                        @endcan
                        <th>@lang('labels.general.sr_no')</th>
                        <th>@lang('labels.backend.lessons.fields.title')</th>
                        <th>Course</th>
                        <th>@lang('Lesson Start Date')</th>
                        <th>@lang('Duration [minutes]')</th>
                        <th>@lang('Attendance [count]')</th>
                        <th>@lang('labels.backend.courses.fields.qr_code')</th>
                        <th>@lang('labels.backend.lessons.fields.published')</th>
                        <th style="text-align:center;">@lang('strings.backend.general.actions') &nbsp;</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>

    </div>
</div>

@stop
@can('lesson_edit')
    <div class="modal fade" id="bulkEditLessonsModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title">Bulk Edit Lessons</h5>
                    <button type="button" class="close" data-dismiss="modal">
                        <span>&times;</span>
                    </button>
                </div>

                <div class="modal-body">

                    <p>
                        Selected: <strong id="bulk-edit-count">0</strong> Lessons
                    </p>

                    <div class="form-group">
                        <label>Published Status</label>
                        <select id="bulk-published" class="form-control">
                            <option value="">Unchanged</option>
                            <option value="1">Published</option>
                            <option value="0">Unpublished</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Free Lesson</label>
                        <select id="bulk-free-lesson" class="form-control">
                            <option value="">Unchanged</option>
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Duration (minutes)</label>
                        <input type="number"
                               id="bulk-duration"
                               class="form-control"
                               min="0"
                               placeholder="Leave blank to keep unchanged">
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button"
                            class="btn btn-secondary"
                            data-dismiss="modal">
                        Cancel
                    </button>

                    <button type="button"
                            class="btn btn-primary"
                            id="save-bulk-edit">
                        Update Selected
                    </button>
                </div>

            </div>
        </div>
    </div>
@endcan
@push('after-scripts')
    <script>
        $(document).ready(function () {
            @php
                $show_deleted = request('show_deleted') == 1 ? 1 : 0;
                $ajaxRoute = route('admin.lessons.get_data', [
                    'show_deleted' => $show_deleted,
                    'course_id' => request('course_id', ''),
                    'status' => request('status', ''),
                ]);
            @endphp

            var ajaxRoute = '{{ $ajaxRoute }}'.replace(/&amp;/g, '&');

            $('#myTable').DataTable({
                processing: true,
                serverSide: true,
                iDisplayLength: 10,
                retrieve: true,
                dom: "<'table-controls'lfB>" +
                    "<'table-responsive't>" +
                    "<'d-flex justify-content-between align-items-center mt-3'ip><'actions'>",
                buttons: [
                    {
                        extend: 'collection',
                        text: '<i class="fa fa-download icon-styles"></i>',
                        className: '',
                        buttons: [
                            {
                                extend: 'csv',
                                text: '{{ trans("datatable.csv") }}',
                                exportOptions: {
                                    columns: [1, 2, 3, 4, 5]
                                }
                            },
                            {
                                extend: 'pdf',
                                text: '{{ trans("datatable.pdf") }}',
                                exportOptions: {
                                    columns: [1, 2, 3, 4, 5]
                                }
                            }
                        ],
                    },
                    {
                        extend: 'colvis',
                        text: '<i class="fa fa-eye icon-styles" aria-hidden="true"></i>',
                        className: '',
                    },
                ],
                ajax: ajaxRoute,
                columns: [
                    @can('lesson_delete')
                        @if(request('show_deleted') != 1)
                            {
                                data: function (data) {
                                    return '<input type="checkbox" class="single" name="id[]" value="' + data.id + '" />';
                                },
                                orderable: false,
                                searchable: false,
                                name: 'lessons.id',
                            },
                        @endif
                    @endcan
                    { data: 'DT_RowIndex', name: 'DT_RowIndex', searchable: false, orderable: false },
                    { data: 'title', name: 'lessons.title' },
                    { data: 'course', name: 'course.title', defaultContent: "{{ __('labels.general.not_available') }}" },
                    { data: 'lesson_start_date', name: 'lessons.lesson_start_date' },
                    { data: 'duration', name: 'lessons.duration' },
                    { data: 'attendance', name: 'attendance', searchable: false, orderable: false },
                    { data: 'qr_code', name: 'qr_code', searchable: false, orderable: false },
                    { data: 'published', name: 'lessons.published' },
                    { data: 'actions', name: 'actions', searchable: false, orderable: false },
                ],
                @can('lesson_delete')
                    @if(request('show_deleted') != 1)
                        columnDefs: [
                            { width: '5%', targets: 0 },
                            { className: 'text-center', targets: [0] },
                        ],
                    @endif
                @endcan
                initComplete: function () {
                    let $searchInput = $('#myTable_filter input[type="search"]');
                    $searchInput
                        .addClass('custom-search')
                        .wrap('<div class="search-wrapper position-relative d-inline-block"></div>')
                        .after('<i class="fa fa-search search-icon"></i>');

                    $('#myTable_length select').addClass('form-select form-select-sm custom-entries');
                },
                createdRow: function (row, data) {
                    $(row).attr('data-entry-id', data.id);
                },
                language: {
                    url: '//cdn.datatables.net/plug-ins/9dcbecd42ad/i18n/{{ $locale_full_name }}.json',
                    buttons: {
                        colvis: '{{ trans("datatable.colvis") }}',
                        pdf: '{{ trans("datatable.pdf") }}',
                        csv: '{{ trans("datatable.csv") }}',
                    },
                    lengthMenu: '{{ trans("datatable.length_menu") }}',
                    search: '',
                },
            });

// Individual lesson selection
$(document).on('change', '#myTable tbody .single', function () {
    updateLessonBulkToolbar();
});

// Select All
$(document).on('change', '#select-all', function () {
    var checked = $(this).is(':checked');

    $('#myTable tbody .single').prop('checked', checked);

    updateLessonBulkToolbar();
});

$(document).on('click', '#bulk-delete-lessons', function () {

    var selectedIds = [];

    $('#myTable tbody .single:checked').each(function () {
        selectedIds.push($(this).val());
    });

    if (selectedIds.length === 0) {
        return;
    }

    if (!confirm('Are you sure you want to delete the selected lessons?')) {
        return;
    }

    $.ajax({
        url: "{{ route('admin.lessons.mass_destroy') }}",
        type: "POST",
        data: {
            _token: "{{ csrf_token() }}",
            ids: selectedIds
        },
        success: function (response) {
            toastr.success('Selected lessons deleted successfully.');

            $('#myTable').DataTable().ajax.reload(null, false);

            $('#select-all').prop('checked', false);

            updateLessonBulkToolbar();
            refreshCourseTable();
        },
        error: function (xhr) {
            toastr.error(
                xhr.responseJSON?.message ||
                'Unable to delete selected lessons.'
            );
        }
    });
});

// Get selected lesson IDs
function getSelectedLessonIds() {
    var ids = [];

    $('#myTable tbody .single:checked').each(function () {
        ids.push($(this).val());
    });

    return ids;
}

// Update toolbar
function updateLessonBulkToolbar() {
    var ids = getSelectedLessonIds();

    $('#selected-lesson-count').text(ids.length);

    if (ids.length > 0) {
        $('#lesson-bulk-toolbar').css('display', 'flex');
    } else {
        $('#lesson-bulk-toolbar').hide();
    }
}

// Refresh table after successful operation
function refreshLessonTable() {
    $('#select-all').prop('checked', false);
    $('#myTable tbody .single').prop('checked', false);

    updateLessonBulkToolbar();

    $('#myTable').DataTable().ajax.reload(null, false);
}

// Common AJAX handler
function submitLessonBulkAction(url, data, message) {

    var ids = getSelectedLessonIds();

    if (!ids.length) {
        toastr.warning('Please select at least one lesson.');
        return;
    }

    if (!confirm(message)) {
        return;
    }

    data.ids = ids;
    data._token = '{{ csrf_token() }}';

    $.ajax({
        url: url,
        type: 'POST',
        data: data,

        success: function (response) {
            var successMessage = response.message ||
                'Selected lessons updated successfully.';

            // Show success notification
            if (typeof toastr !== 'undefined') {
                toastr.success(successMessage);
            } else {
                alert(successMessage);
            }

            // Close Bulk Edit modal
            $('#bulkEditLessonsModal').modal('hide');

            // Clear selected checkboxes
            $('#select-all').prop('checked', false);
            $('#myTable tbody .single').prop('checked', false);

            // Hide toolbar
            $('#lesson-bulk-toolbar').hide();

            // Refresh the complete page after notification
            setTimeout(function () {
                window.location.reload();
            }, );
        },

        error: function (xhr) {
            console.error('Bulk action error:', xhr);

            var message = xhr.responseJSON?.message ||
                'Unable to complete the operation.';

            if (xhr.responseJSON?.errors) {
                message = Object.values(xhr.responseJSON.errors)
                    .flat()
                    .join('\n');
            }

            toastr.error(message);
        }
    });
}

// Individual checkbox
$(document).on(
    'change',
    '#myTable tbody .single',
    updateLessonBulkToolbar
);

// Select All
$(document).on('change', '#select-all', function () {
    $('#myTable tbody .single').prop(
        'checked',
        $(this).is(':checked')
    );

    updateLessonBulkToolbar();
});

// Bulk Edit
$(document).on('click', '#bulk-edit-lessons', function (e) {
    e.preventDefault();

    var ids = getSelectedLessonIds();

    if (!ids.length) {
        toastr.warning('Please select at least one lesson.');
        return;
    }

    $('#bulk-edit-count').text(ids.length);

    $('#bulk-published').val('');
    $('#bulk-free-lesson').val('');
    $('#bulk-duration').val('');

    $('#bulkEditLessonsModal').modal('show');
});

// Save Bulk Edit
$(document).on('click', '#save-bulk-edit', function (e) {
    e.preventDefault();

    submitLessonBulkAction(
        "{{ route('admin.lessons.mass_update') }}",
        {
            published: $('#bulk-published').val(),
            free_lesson: $('#bulk-free-lesson').val(),
            duration: $('#bulk-duration').val()
        },
        'Update the selected lessons?'
    );
});

// Publish
$(document).on('click', '#bulk-publish-lessons', function (e) {
    e.preventDefault();

    submitLessonBulkAction(
        "{{ route('admin.lessons.bulk_status') }}",
        { published: 1 },
        'Publish the selected lessons?'
    );
});

// Unpublish
$(document).on('click', '#bulk-unpublish-lessons', function (e) {
    e.preventDefault();

    submitLessonBulkAction(
        "{{ route('admin.lessons.bulk_status') }}",
        { published: 0 },
        'Unpublish the selected lessons?'
    );
});

// Delete
$(document).on('click', '#bulk-delete-lessons', function (e) {
    e.preventDefault();

    submitLessonBulkAction(
        "{{ route('admin.lessons.mass_destroy') }}",
        {},
        'Delete the selected lessons?'
    );
});

            $('.select2').select2();

            function applyFilters() {
                var courseId = $('#course_id').val();
                var status = $('#status_filter').val();
                var params = [];

                if (courseId) params.push('course_id=' + encodeURIComponent(courseId));
                if (status) params.push('status=' + encodeURIComponent(status));

                window.location.href = '{{ route('admin.lessons.index') }}'
                    + (params.length ? '?' + params.join('&') : '');
            }

            $(document).on('change', '#course_id, #status_filter', applyFilters);
        });
    </script>
@endpush
