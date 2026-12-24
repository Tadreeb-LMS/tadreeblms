@inject('request', 'Illuminate\Http\Request')
@extends('backend.layouts.app')
@section('title', __('labels.backend.courses.title') . ' | ' . app_name())
@push('after-styles')
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.css" rel="stylesheet" />
     <style>
    .dropdown-item{
        border-bottom: none;
    }
    .dropdown-menu{
        padding: 5px;
    }
    </style>

@endpush

@section('content')
   
<div class="pb-3 d-flex justify-content-between align-items-center">
   <h4>
      @lang('labels.backend.courses.title')
   </h4>
   <div class="d-flex">
       @can('course_create')
          <div class="">
               <a href="{{ route('admin.courses.create', request('cat_id') ? ['cat_id' => request('cat_id')] : []) }}" class="btn add-btn">@lang('strings.backend.general.app_add_new')</a>

          </div>
      @endcan
     
   </div>
   
</div>
    <div class="card">
        <!-- <div class="card-header">
            
            <h3 class="page-title float-left mb-0">@lang('labels.backend.courses.title')</h3>
            @can('course_create')
                <div class="float-right">
                    <a href="{{ route('admin.courses.create') }}" class="btn btn-success">@lang('strings.backend.general.app_add_new')</a>

                </div>
            @endcan
        </div> -->
        <div class="card-body">
            {{-- Advanced Filters Section --}}
            <div class="row mb-4">
                <div class="col-md-3">
                    <label for="filter_status" class="font-weight-bold">{{ __('course_pages.admin_index.status_filter') }}</label>
                    <select id="filter_status" class="form-control">
                        <option value="">{{ __('course_pages.admin_index.all') }}</option>
                        <option value="published">{{ __('course_pages.admin_index.published') }}</option>
                        <option value="draft">{{ __('course_pages.admin_index.draft') }}</option>
                        <option value="expired">{{ __('course_pages.admin_index.expired') }}</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter_category" class="font-weight-bold">{{ __('course_pages.admin_index.category_filter') }}</label>
                    <select id="filter_category" class="form-control">
                        <option value="">{{ __('course_pages.admin_index.all_categories') }}</option>
                        @foreach($categories as $id => $name)
                            <option value="{{ $id }}" @if(request('cat_id') == $id) selected @endif>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter_teacher" class="font-weight-bold">{{ __('course_pages.admin_index.trainer_filter') }}</label>
                    <select id="filter_teacher" class="form-control">
                        <option value="">{{ __('course_pages.admin_index.all_trainers') }}</option>
                        @foreach($teachers as $id => $name)
                            <option value="{{ $id }}" {{ request('teacher_id') == $id ? 'selected' : '' }}>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 align-self-end">
                    <button id="btn_filter" class="btn btn-primary"><i class="fa fa-filter"></i> {{ __('course_pages.admin_index.apply_filter') }}</button>
                    <button id="btn_reset" class="btn btn-secondary"><i class="fa fa-undo"></i> {{ __('course_pages.admin_index.reset') }}</button>
                </div>
            </div>

            <div class="table-responsive">
                @if(auth()->user()->can('course_edit') || auth()->user()->can('course_delete'))
                    @if (request('show_deleted') != 1)
                        <div id="course-bulk-toolbar"
                            class="d-flex align-items-center mb-3"
                            style="display:none; gap:12px;">

                            <strong id="selected-course-count">
                                0 courses selected
                            </strong>

                            <div class="dropdown">
                                <button class="btn btn-primary dropdown-toggle"
                                        type="button"
                                        id="courseBulkActions"
                                        data-toggle="dropdown"
                                        aria-haspopup="true"
                                        aria-expanded="false">
                                    <i class="fa fa-tasks"></i>
                                    Bulk Actions
                                </button>

                                <div class="dropdown-menu"
                                    aria-labelledby="courseBulkActions">

                                    @if(auth()->user()->can('course_edit') || auth()->user()->can('course_delete'))
                                        <a class="dropdown-item"
                                        href="javascript:void(0)"
                                        data-bulk-action="edit">
                                            <i class="fa fa-edit"></i>
                                            Edit Selected Courses
                                        </a>

                                        <a class="dropdown-item"
                                        href="javascript:void(0)"
                                        data-bulk-action="category">
                                            <i class="fa fa-folder"></i>
                                            Change Category
                                        </a>

                                        <a class="dropdown-item"
                                        href="javascript:void(0)"
                                        data-bulk-action="publish">
                                            <i class="fa fa-check-circle"></i>
                                            Publish
                                        </a>

                                        <a class="dropdown-item"
                                        href="javascript:void(0)"
                                        data-bulk-action="draft">
                                            <i class="fa fa-file"></i>
                                            Move to Draft
                                        </a>
                                    @endcan

                                    @if(auth()->user()->can('course_edit') || auth()->user()->can('course_delete'))
                                        <div class="dropdown-divider"></div>

                                        <a class="dropdown-item text-danger"
                                        href="javascript:void(0)"
                                        data-bulk-action="delete">
                                            <i class="fa fa-trash"></i>
                                            Delete Selected Courses
                                        </a>
                                    @endcan

                                </div>
                            </div>
                        </div>
                    @endif
                @endcan

                <div class="d-block">
                    <ul class="list-inline">
                        <li class="list-inline-item">
                            <a href="{{ route('admin.courses.index') }}"
                                style="{{ request('show_deleted') == 1 ? '' : 'font-weight: 700' }}">{{ trans('labels.general.all') }}</a>
                        </li>
                        |
                        <li class="list-inline-item">
                            <a href="{{ route('admin.courses.index') }}?show_deleted=1"
                                style="{{ request('show_deleted') == 1 ? 'font-weight: 700' : '' }}">{{ trans('labels.general.trash') }}</a>
                        </li>
                    </ul>
                </div>

                <table id="myTable"
                    class="table custom-teacher-table table-striped  @can('course_delete') @if (request('show_deleted') != 1) dt-select @endif @endcan" style="width: 2100px;">
                    <thead>
                        <tr>
                            @if(auth()->user()->can('course_edit') || auth()->user()->can('course_delete'))
                                @if (request('show_deleted') != 1)
                                    <th style="text-align:center;"><input type="checkbox" class="mass" id="select-all" /></th>
                                @endif
                            @endcan




                            <th>{{ __('course_pages.admin_index.course_code') }}</th>
                            <th>{{ __('course_pages.admin_index.course_language') }}</th>
                            <th>@lang('labels.backend.courses.fields.title')</th>
                            <!-- <th>@lang('Arabic Title')</th> -->
                            <th>{{ __('course_pages.admin_index.course_type') }}</th>
                            <th>@lang('labels.backend.courses.fields.category')</th>
                            <th>@lang('labels.backend.courses.fields.price')</th>
                            
                            {{-- Show the Trainer column for any role with the
                                 trainer_access permission, not only the
                                 built-in 'administrator' role, so custom
                                 admin roles also see facilitator info. --}}
                            @can('trainer_access')
                                <th>@lang('labels.backend.courses.fields.teachers')</th>
                            @endcan
                            {{-- <th>@lang('Assignment')</th> --}}
                            <th>{{ __('course_pages.admin_index.total_students_enrolled') }}</th>
                            <th>{{ __('course_pages.admin_index.total_duration') }}</th>
                            <th>@lang('labels.backend.courses.fields.status')</th>
                            <th>{{ __('course_pages.admin_index.start_date') }}</th>
                            <th>{{ __('course_pages.admin_index.expiry_date') }}</th>
                            <th>@lang('labels.backend.courses.fields.qr_code')</th>
                            <th>@lang('labels.backend.lessons.title')</th>
                            <th>{{ __('course_pages.admin_index.test') }}</th>
                            <th>{{ __('course_pages.admin_index.assessment') }}</th>
                            <th>{{ __('course_pages.admin_index.feedback') }}</th>
                            @if (request('show_deleted') == 1)
                                <th >@lang('strings.backend.general.actions')</th>
                            @else
                                <th style="text-align:center;width:150px">@lang('strings.backend.general.actions')</th>
                            @endif
                        </tr>
                    </thead>

                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @if(session('course_created'))
<div class="modal fade" id="courseCreatedModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">{{ __('course_pages.admin_index.course_created') }}</h5>
            </div>

            <div class="modal-body text-center">
                <p>
                    {{ __('course_pages.admin_index.course_created_success') }}
                    {{ __('course_pages.admin_index.assign_course_prompt') }}
                </p>
            </div>

            <div class="modal-footer justify-content-center">

          <a href="{{ route('admin.asmnt_0_withcourse') }}?course_id={{ session('course_id') }}"
   class="btn btn-success">
    {{ __('course_pages.admin_index.yes_assign_now') }}
</a>

                <button type="button" class="btn btn-secondary"
                        data-dismiss="modal">
                    {{ __('course_pages.admin_index.assign_later') }}
                </button>

            </div>

        </div>
    </div>
</div>
@endif

<div class="modal fade" id="bulkEditCourseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Edit Selected Courses</h5>
                <button type="button" class="close" data-dismiss="modal">
                    &times;
                </button>
            </div>

            <div class="modal-body">

                <p id="bulk-edit-count"></p>

                <div class="form-group">
                    <label>Course Language</label>
                    <input type="text"
                           id="bulk_course_lang"
                           class="form-control"
                           placeholder="Leave blank to keep unchanged">
                </div>

                <div class="form-group">
                    <label>Course Price</label>
                    <input type="number"
                           id="bulk_course_price"
                           class="form-control"
                           min="0"
                           step="0.01"
                           placeholder="Leave blank to keep unchanged">
                </div>

                <div class="form-group">
                    <label>Include in KPI</label>
                    <select id="bulk_include_in_kpi"
                            class="form-control">
                        <option value="">Unchanged</option>
                        <option value="1">Yes</option>
                        <option value="0">No</option>
                    </select>
                </div>

            </div>

            <div class="modal-footer">

                <button type="button"
                        class="btn btn-secondary"
                        data-dismiss="modal">
                    Cancel
                </button>

                <button type="button"
                        id="saveBulkCourseEdit"
                        class="btn btn-primary">
                    Update Courses
                </button>

            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="bulkCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Change Course Category</h5>
                <button type="button" class="close" data-dismiss="modal">
                    &times;
                </button>
            </div>

            <div class="modal-body">

                <p id="bulk-category-count"></p>

                <label>Select New Category</label>

                <select id="bulk_category_id" class="form-control">
                    <option value="">Select Category</option>

                    @foreach($categories as $id => $name)
                        <option value="{{ $id }}">
                            {{ $name }}
                        </option>
                    @endforeach

                </select>

            </div>

            <div class="modal-footer">

                <button type="button"
                        class="btn btn-secondary"
                        data-dismiss="modal">
                    Cancel
                </button>

                <button type="button"
                        id="saveBulkCategory"
                        class="btn btn-primary">
                    Update Category
                </button>

            </div>

        </div>
    </div>
</div>

@stop

@push('after-scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
@if(session('course_created'))
<script>
window.addEventListener('load', function () {
    setTimeout(function(){
        $('#courseCreatedModal').modal('show');
    }, 500);
});
</script>
@endif
    <script>
        $(document).ready(function() {
            // Use one base route; pass filter values through the ajax `data`
            // callback below so they're sent on every paginated request
            // instead of being baked into the URL (which caused duplicate
            // query params and stale pages when navigating).
            var route = '{{ route('admin.courses.get_data') }}';

            var initialShowDeleted = '{{ request('show_deleted') }}';
            var initialTeacherId = '{{ request('teacher_id') }}';
            var initialCatId = '{{ request('cat_id') }}';

            $('#myTable').DataTable({
                processing: true,
                serverSide: true,
                pageLength: 10,
                //retrieve: true,
                dom: "<'table-controls'lfB>" +
                     "<'table-responsive't>" +
                     "<'d-flex justify-content-between align-items-center mt-3'ip><'actions'>",
                       buttons: [{
                    extend: 'collection',
                    text: '<i class="fa fa-download icon-styles"></i>',
                    className: '',
                    buttons: [{
                            extend: 'csv',
                            action: function(e, dt, button, config) {

                            $.ajax({
                                url: `/user/exportCourseAsCsv`,
                                method: "GET",
                                xhrFields: {
                                    responseType: "blob",
                                },
                                beforeSend: function() {
                                    $("#loader").removeClass("d-none");
                                },
                                complete: function() {
                                    $("#loader").addClass("d-none");
                                },
                                success: function(data, status, xhr) {
                                    var blob = new Blob([data], {
                                        type: xhr.getResponseHeader(
                                            "Content-Type"),
                                    });
                                    var link = document.createElement("a");
                                    link.href = window.URL.createObjectURL(blob);
                                    link.download = "courses.csv";
                                    document.body.appendChild(link);
                                    link.click();
                                    document.body.removeChild(link);
                                },
                                error: function(xhr, status, error) {
                                    console.error("Error downloading file:", error);
                                },
                            });
                        },
                            text: 'CSV',
                            exportOptions: {
                                columns: [1, 2, 3, 4, 5, 6]
                            }
                        },
                        {
                            extend: 'pdf',
                            text: 'PDF',
                            exportOptions: {
                                columns: [1, 2, 3, 4, 5, 6]
                            }
                        }
                    ]
                },
                {
                    extend: 'colvis',
                    text: '<i class="fa fa-eye icon-styles" aria-hidden="" ></i>',
                },
            ],
               
                ajax: {
                    url: route,
                    type: 'GET',
                    cache: false,
                    data: function (d) {
                        d.status = $('#filter_status').val() || '';
                        d.teacher_id = $('#filter_teacher').val() || '';
                        d.cat_id = $('#filter_category').val() || '';

                        console.log('COURSE DATATABLE REQUEST:', {
                            search: d.search ? d.search.value : '',
                            status: d.status,
                            teacher_id: d.teacher_id,
                            cat_id: d.cat_id
                        });

                        if (initialShowDeleted === '1') {
                            d.show_deleted = 1;
                        }
                    }
                },
                columns: [
                    @if(auth()->user()->can('course_edit') || auth()->user()->can('course_delete'))
                    @if (request('show_deleted') != 1)
                        {
                            "data": function(data) {
                                return '<input type="checkbox" class="single" name="id[]" value="' +
                                    data.id + '" />';
                            },
                            "orderable": false,
                            "searchable": false,
                            "name": "id"
                        },
                    @endif
                    @endcan

                    {
                        data: "course_code",
                        name: 'course_code'
                    },
                    {
                        data: "course_lang",
                        name: 'course_lang'
                    },
                    {
                        data: "title",
                        name: 'title'
                    },
                    // {
                    //     data: "arabic_title",
                    //     name: 'arabic_title'
                    // },
                    {
                        data: "course_type",
                        name: 'is_online',
                        orderable: true,
                        searchable: true
                    },
                    {
                        data: "category",
                        name: 'category',
                        searchable: false,
                        orderable: false
                    },
                    {
    data: "price",
    name: 'price'
},
                    // {data: "department", name: 'department'},
                    @can('trainer_access')
                        // {data: "DT_RowIndex", name: 'DT_RowIndex', searchable: false, orderable:false},
                        // {data: "id", name: 'id'},
                        {
                            data: "teachers",
                            name: 'teachers',
                            searchable: false,
                            orderable: false
                        },
                    @endcan
                    {
                        data: "total_students_enrolled",
                        name: "total_students_enrolled",
                        searchable: false,
                        orderable: false
                    },
                    {   
                        data:"duration",
                        name:"duration",
                        searchable: false,
                        orderable: false

                    },
                    {
                        data: "status",
                        name: "status",
                        searchable: false,
                        orderable: false
                    },
                    {
    data: "start_date",
    name: "start_date"
},
{
    data: "expire_at",
    name: "expire_at"
},
                    {
                        data: "qr_code",
                        name: "qr_code",
                        searchable: false,
                        orderable: false
                    },
                   
                    {
                        data: "lessons",
                        name: "lessons",
                        searchable: false,
                        orderable: false
                    },
                    {
                        data: "tests",
                        name: "tests",
                        searchable: false,
                        orderable: false
                    },
                    {   data: "assignment", 
                        name: "assignment",
                        searchable: false,
                        orderable: false
                    },
                    {   data: "feedback", 
                        name: "feedback",
                        searchable: false,
                        orderable: false
                    },
                    {
                        data: "actions",
                        name: "actions",
                        searchable: false,
                        orderable: false
                    }
                ],
                @if(auth()->user()->can('course_edit') || auth()->user()->can('course_delete'))
                @if (request('show_deleted') != 1)
                    columnDefs: [{
                            "width": "5%",
                            "targets": 0
                        },
                        {
                            "className": "text-center",
                            "targets": [0]
                        }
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
  
                drawCallback: function () {
                    if (typeof addDeleteForms === 'function') {
                        addDeleteForms();
                    }
                    updateCourseBulkToolbar();
                },
                createdRow: function(row, data, dataIndex) {
                    $(row).attr('data-entry-id', data.id);
                },
                language: {
                    url: "//cdn.datatables.net/plug-ins/9dcbecd42ad/i18n/{{ $locale_full_name }}.json",
                    buttons: {
                        colvis: '{{ trans('datatable.colvis') }}',
                        pdf: '{{ trans('datatable.pdf') }}',
                        csv: '{{ trans('datatable.csv') }}',
                    },
                    lengthMenu: '{{ trans('datatable.length_menu') }}',
                    search:"",
    
                }
            });

            // =======================================
            // COURSE BULK ACTIONS
            // ========================================

            // Get selected course IDs
            function getSelectedCourseIds() {
                return $('#myTable tbody .single:checked')
                    .map(function () {
                        return $(this).val();
                    })
                    .get();
            }

            // Update toolbar
            function updateCourseBulkToolbar() {

                let selectedIds = getSelectedCourseIds();

                $('#selected-course-count').text(
                    selectedIds.length + ' courses selected'
                );

                $('#course-bulk-toolbar').toggle(selectedIds.length > 0);

                return selectedIds;
            }

            // Select All checkbox
            $(document).on('change', '#select-all', function () {

                let checked = $(this).is(':checked');

                $('#myTable tbody .single').prop('checked', checked);

                updateCourseBulkToolbar();
            });

            // Individual checkbox
            $(document).on('change', '#myTable tbody .single', function () {

                let total = $('#myTable tbody .single').length;
                let selected = $('#myTable tbody .single:checked').length;

                $('#select-all').prop(
                    'checked',
                    total > 0 && total === selected
                );

                updateCourseBulkToolbar();
            });

            // Clear selection and refresh table
            function refreshCourseTable() {

                $('#select-all').prop('checked', false);

                $('#myTable tbody .single').prop('checked', false);

                $('#myTable').DataTable().ajax.reload(function () {
                    updateCourseBulkToolbar();
                }, false);

                updateCourseBulkToolbar();
            }

            // Show AJAX errors
            function showBulkError(xhr) {

                let message = 'Something went wrong.';

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }

                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    let errors = Object.values(xhr.responseJSON.errors).flat();
                    message = errors.join('<br>');
                }

                toastr.error(message);
            }

            // ========================================
            // EDIT SELECTED COURSES
            // ========================================

            $(document).on('click', '[data-bulk-action="edit"]', function (e) {

                e.preventDefault();

                let ids = getSelectedCourseIds();

                if (!ids.length) {
                    toastr.warning('Please select courses first.');
                    return;
                }

                $('#bulk-edit-count').text(
                    ids.length + ' courses selected'
                );

                $('#bulk_course_lang').val('');
                $('#bulk_course_price').val('');
                $('#bulk_include_in_kpi').val('');

                $('#bulkEditCourseModal').modal('show');
            });

            // Save bulk edit
            $('#saveBulkCourseEdit').on('click', function () {

                let ids = getSelectedCourseIds();
                let button = $(this);

                if (!ids.length) {
                    toastr.warning('Please select courses first.');
                    return;
                }

                $.ajax({

                    url: '{{ route("admin.courses.bulk_update") }}',

                    type: 'POST',

                    dataType: 'json',

                    data: {
                        _token: '{{ csrf_token() }}',
                        ids: ids,
                        course_lang: $('#bulk_course_lang').val(),
                        price: $('#bulk_course_price').val(),
                        include_in_kpi: $('#bulk_include_in_kpi').val()
                    },

                    beforeSend: function () {
                        button.prop('disabled', true).text('Updating...');
                    },

                    success: function (response) {

                        toastr.success(response.message);

                        $('#bulkEditCourseModal').modal('hide');

                        refreshCourseTable();
                    },

                    error: function (xhr) {
                        showBulkError(xhr);
                    },

                    complete: function () {
                        button.prop('disabled', false).text('Update Courses');
                    }

                });
            });

            // ========================================
            // CHANGE CATEGORY
            // ========================================

            $(document).on('click', '[data-bulk-action="category"]', function (e) {

                e.preventDefault();

                let ids = getSelectedCourseIds();

                if (!ids.length) {
                    toastr.warning('Please select courses first.');
                    return;
                }

                $('#bulk-category-count').text(
                    ids.length + ' courses selected'
                );

                $('#bulk_category_id').val('');

                $('#bulkCategoryModal').modal('show');
            });

            // Save category
            $('#saveBulkCategory').on('click', function () {

                let ids = getSelectedCourseIds();
                let categoryId = $('#bulk_category_id').val();
                let button = $(this);

                if (!ids.length) {
                    toastr.warning('Please select courses first.');
                    return;
                }

                if (!categoryId) {
                    toastr.warning('Please select a category.');
                    return;
                }

                button.prop('disabled', true).text('Updating...');

                $.ajax({

                    url: '{{ route("admin.courses.bulk_action") }}',

                    type: 'POST',

                    dataType: 'json',

                    data: {
                        _token: '{{ csrf_token() }}',
                        ids: ids,
                        action: 'category',
                        category_id: categoryId
                    },

                    success: function (response) {

                        toastr.success(response.message);

                        $('#bulkCategoryModal').modal('hide');

                        refreshCourseTable();
                    },

                    error: function (xhr) {
                        showBulkError(xhr);
                    },

                    complete: function () {
                        button.prop('disabled', false).text('Update Category');
                    }

                });
            });

            // ========================================
            // PUBLISH / MOVE TO DRAFT
            // ========================================

            function executeCourseBulkAction(action) {

                let ids = getSelectedCourseIds();

                if (!ids.length) {
                    toastr.warning('Please select courses first.');
                    return;
                }

                let actionMessages = {
                    publish: 'Are you sure you want to publish selected courses?',
                    draft: 'Are you sure you want to move selected courses to Draft?'
                };

                if (!confirm(actionMessages[action])) {
                    return;
                }

                $.ajax({

                    url: '{{ route("admin.courses.bulk_action") }}',

                    type: 'POST',

                    dataType: 'json',

                    data: {
                        _token: '{{ csrf_token() }}',
                        ids: ids,
                        action: action
                    },

                    success: function (response) {

                        if (response.updated_count > 0) {
                            toastr.success(response.message);
                        } else {
                            toastr.warning(response.message);
                        }

                        if (response.skipped_count > 0) {
                            toastr.warning(
                                response.skipped_count +
                                ' course(s) were skipped.'
                            );
                        }

                        refreshCourseTable();
                    },

                    error: function (xhr) {
                        showBulkError(xhr);
                    }

                });
            }

            // Publish
            $(document).on('click', '[data-bulk-action="publish"]', function (e) {

                e.preventDefault();

                executeCourseBulkAction('publish');
            });

            // Move to Draft
            $(document).on('click', '[data-bulk-action="draft"]', function (e) {

                e.preventDefault();

                executeCourseBulkAction('draft');
            });

            // ========================================
            // DELETE SELECTED COURSES
            // ========================================

            $(document).on('click', '[data-bulk-action="delete"]', function (e) {

                e.preventDefault();

                let ids = getSelectedCourseIds();

                if (!ids.length) {
                    toastr.warning('Please select courses first.');
                    return;
                }

                if (!confirm(
                    'Are you sure you want to delete ' +
                    ids.length + ' selected courses?'
                )) {
                    return;
                }

                $.ajax({

                    url: '{{ route("admin.courses.mass_destroy") }}',

                    type: 'POST',

                    dataType: 'json',

                    data: {
                        _token: '{{ csrf_token() }}',
                        ids: ids
                    },

                    success: function (response) {

                        if (response.deleted_count > 0) {
                            toastr.success(response.message);
                        } else {
                            toastr.warning(response.message);
                        }

                        if (response.skipped_count > 0) {
                            toastr.warning(
                                response.skipped_count +
                                ' course(s) could not be deleted.'
                            );
                        }

                        refreshCourseTable();
                    },

                    error: function (xhr) {
                        showBulkError(xhr);
                    }

                });

            });
           
            $('#btn_filter').on('click', function (e) {
                e.preventDefault();

                var table = $('#myTable').DataTable();

                table.ajax.reload(null, true);
            });

            $('#btn_reset').on('click', function (e) {
                e.preventDefault();

                $('#filter_status').val('');
                $('#filter_teacher').val('');
                $('#filter_category').val('');

                var table = $('#myTable').DataTable();

                // Clear global DataTables search as well.
                table.search('');

                table.ajax.reload(null, true);
            });
        });

        
        $(document).on('click', '.copy-offline-link', function (e) {
            e.preventDefault();
            //alert("hi")
            const textToCopy = $(this).attr('data-url');
            const tempInput = document.createElement('textarea');
            tempInput.value = textToCopy;
            document.body.appendChild(tempInput);
            tempInput.select();
            try {
                document.execCommand('copy');
                toastr.success('{{ __('course_pages.admin_index.link_copied_success') }}');
            } catch (err) {
                toastr.error('{{ __('course_pages.admin_index.link_copy_failed') }}');
            }
            document.body.removeChild(tempInput);
        });

       
        
    </script>
@endpush