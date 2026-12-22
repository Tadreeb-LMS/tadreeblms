@extends('backend.layouts.app')

@section('title', app_name() . ' | ' . __('labels.backend.access.users.management'))
@push('after-styles')
<link rel="stylesheet" href="{{asset('assets/css/colors/switch.css')}}">
 <style>
         #myTable {
        table-layout: fixed !important;
        width: 100% !important;
    }
    .dropdown-item{
        border-bottom: none;
    }
    </style>

@endpush

@section('breadcrumb-links')
    @include('backend.auth.user.includes.breadcrumb-links')
@endsection

@section('content')
@include('backend.includes.license-warning')

<div class="pb-3 d-flex justify-content-between align-items-center">
    <h4>
           {{ __('labels.backend.access.users.management') }}
                <small class="text-muted ml-3">{{ __('labels.backend.access.users.active') }}</small>
    </h4>
     <div class="">
                   @include('backend.auth.user.includes.header-buttons')
            </div>
</div>
    <div class="card">
        <div class="card-body">
        

            <div class="row mt-4">
                <div class="col">

                    <div class="table-responsive">
                        <button id="bulk-edit-btn" class="btn btn-primary mb-2" style="display:none;">
                            Bulk Edit
                        </button>
                        <table id="myTable" class="table dt-select custom-teacher-table table-striped" style="width: 2500px;">
                            <thead>
                            <tr>
                                <th>
                                    <input type="checkbox" id="select-all">
                                </th>
                                <th style="width: 100px;">@lang('labels.general.sr_no')</th>
                                {{-- <th style="width: 100px;">@lang('labels.general.id')</th> --}}
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.first_name')</th>
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.last_name')</th>
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.email')</th>
                                <th style="width: 100px;">{{ __('admin_pages.auth_users.department') }}</th>
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.confirmed')</th>
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.roles')</th>
                                <th style="width: 130px;">@lang('labels.backend.access.users.table.other_permissions')</th>
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.social')</th>
                                <th style="width: 100px;">@lang('labels.backend.access.users.table.last_updated')</th>
                                <th style="width: 300px;" class="text-center">@lang('labels.general.actions')</th>
                            </tr>
                            </thead>
                            <tbody>

                            </tbody>
                        </table>
                    </div>
                </div><!--col-->
            </div><!--row-->

        </div><!--card-body-->
    </div><!--card-->
    <div class="modal fade" id="bulkEditModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="bulk-edit-form">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5>Bulk Edit Users</h5>
                </div>

                <div class="modal-body">

                    <input type="hidden" name="user_ids" id="user_ids">

                    <!-- Department -->
                    <div class="form-group">
                        <label>Department</label>
                        <select name="department_id" class="form-control">
                            <option value="">Unchanged</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->title }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Confirmed -->
                    <div class="form-group">
                        <label>Confirmed</label>
                        <select name="confirmed" class="form-control">
                            <option value="">Unchanged</option>
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>

                    <!-- Role -->
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role" class="form-control">
                            <option value="">Unchanged</option>
                            @foreach($roles as $role)
                                <option value="{{ $role->name }}">{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="submit" class="btn btn-success">Update</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection


@push('after-scripts')
<script>
let selectedUsers = [];

// Handle checkbox click (WORKS WITH DATATABLE)
$(document).on('change', '.user-checkbox', function () {
    let id = $(this).val();

    if ($(this).is(':checked')) {
        selectedUsers.push(id);
    } else {
        selectedUsers = selectedUsers.filter(i => i != id);
    }

    toggleButton();
});

// Select all
$(document).on('change', '#select-all', function () {
    let isChecked = $(this).is(':checked');

    $('.user-checkbox').each(function () {
        $(this).prop('checked', isChecked);

        let id = $(this).val();

        if (isChecked && !selectedUsers.includes(id)) {
            selectedUsers.push(id);
        }

        if (!isChecked) {
            selectedUsers = [];
        }
    });

    toggleButton();
});

// Show/hide button
function toggleButton() {
    $('#bulk-edit-btn').toggle(selectedUsers.length > 0);
}

// Open modal
$('#bulk-edit-btn').on('click', function () {
    $('#user_ids').val(selectedUsers.join(','));
    $('#bulkEditModal').modal('show');
});

function showBulkNotification(type, message) {

    if (window.toastr && typeof window.toastr[type] === 'function') {
        window.toastr[type](message);
    } else {
        // Fallback when Toastr is unavailable
        alert(message);
    }
}
// Submit


$('#bulk-edit-form').on('submit', function (e) {
    e.preventDefault();

    var $form = $(this);
    var $submitButton = $form.find('button[type="submit"]');

    if ($submitButton.prop('disabled')) {
        return;
    }

    if (selectedUsers.length === 0) {
        showBulkNotification('warning', 'Please select at least one user.');
        return;
    }

    var department = $form.find('[name="department_id"]').val();
    var confirmed = $form.find('[name="confirmed"]').val();
    var role = $form.find('[name="role"]').val();

    if (!department && confirmed === '' && !role) {
        showBulkNotification(
            'warning',
            'Please select at least one field to update.'
        );
        return;
    }

    $submitButton.prop('disabled', true).text('Updating...');

    $.ajax({
        url: "{{ route('admin.auth.users.bulk.update') }}",
        method: "POST",
        timeout: 30000,

        data: {
            _token: $form.find('input[name="_token"]').val(),
            user_ids: selectedUsers,
            department_id: department,
            confirmed: confirmed,
            role: role
        },

        success: function (response) {

            if (response.success) {

                $('#bulkEditModal').modal('hide');

                showBulkNotification(
                    'success',
                    response.message || 'Users updated successfully.'
                );

                selectedUsers = [];

                $('#select-all').prop('checked', false);
                $('.user-checkbox').prop('checked', false);

                toggleButton();

                $('#myTable').DataTable().ajax.reload(null, false);

                $form[0].reset();

            } else {

                showBulkNotification(
                    'error',
                    response.message || 'Unable to update users.'
                );
            }
        },

        error: function (xhr, status) {

            var message = 'Failed to update users. Please try again.';

            if (status === 'timeout') {
                message = 'Request timed out. Please check whether the update was completed before retrying.';
            } else if (xhr.responseJSON) {

                if (xhr.responseJSON.errors) {
                    message = Object.values(xhr.responseJSON.errors)
                        .flat()
                        .join('\n');
                } else if (xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }
            }

            showBulkNotification('error', message);

            console.error('Bulk update error:', xhr.responseText);
        },

        complete: function () {

            // Always restore the Update button
            $submitButton.prop('disabled', false);
            $submitButton.text('Update');

        }
    });
});

</script>
    <script>
        $(document).ready(function () {
            var route = '{{route('admin.auth.user.getData')}}';

            var myTable = $('#myTable').DataTable({
                autoWidth: false,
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
                text: 'CSV',
                exportOptions: {
                    columns: [1, 2, 3, 4, 5]
                }
            },
            {
                extend: 'pdf',
                text: 'PDF',
                exportOptions: {
                    columns: [1, 2, 3, 4, 5]
                }
            }
        ]
    },
      {extend: 'colvis',
    text: '<i class="fa fa-eye icon-styles" aria-hidden="true"></i>',
    className: ''},
],
                ajax: {
                    url: route,
                    data: function (d) {
                        d.role = $('#roles').val();
                    }
                },
                columns: [
                    {
                        data: 'id',
                        name: 'id',
                        orderable: false,
                        searchable: false,
                        render: function (data) {
                            return `<input type="checkbox" class="user-checkbox" value="${data}">`;
                        }
                    },
                    {data: "DT_RowIndex", name: 'DT_RowIndex', "orderable": false, "searchable": false},
                    // {data: "id", name: 'id', "orderable": false},
                    {data: "first_name", name: 'first_name'},
                    {data: "last_name", name: 'last_name'},
                    {data: "email", name: "email"},
                    {data: "department", name: "department", orderable: false, searchable: false},
                    {data: "confirmed_label", name: "confirmed_label"},
                    {data: "roles", name: "roles.name", render: function(data, type, row) {
                        if (!data || data.length === 0) return "{{ __('labels.general.not_available') }}";
                        var mapped = data.map(function(r) {
                            if (r.id == 2) return 'Trainer';
                            if (r.id == 3) return 'Trainee';
                            return r.name;
                        });
                        return mapped.join(', ');
                    }},
                    {data: "permissions_label", name: "permissions.name"},
                    {data: "social_buttons", name: "social_accounts.provider", "searchable": false},
                    {data: "last_updated", name: "last_updated"},
                    {data: "actions", name: "actions", "searchable": false}
                ],

  initComplete: function () {
                     let $searchInput = $('#myTable_filter input[type="search"]');
    $searchInput
        .addClass('custom-search')
        .wrap('<div class="search-wrapper position-relative d-inline-block"></div>')
        .after('<i class="fa fa-search search-icon"></i>');

    $('#myTable_length select').addClass('form-select form-select-sm custom-entries');
                },

                createdRow: function (row, data, dataIndex) {
                    $(row).attr('data-entry-id', data.id);
                },
                language: {
                    url: "//cdn.datatables.net/plug-ins/9dcbecd42ad/i18n/{{$locale_full_name}}.json",
                    buttons: {
                        colvis: '{{trans("datatable.colvis")}}',
                        pdf: '{{trans("datatable.pdf")}}',
                        csv: '{{trans("datatable.csv")}}',
                    },
                   search:"",
                }
            });


            $(document).on('change', '#roles', function (e) {
                myTable.draw();
                e.preventDefault();
            });
        });

    </script>

@endpush