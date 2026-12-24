<?php

namespace App\Http\Controllers\Backend\Admin;


use App\Exports\CoursesExport;
use App\Models\Auth\User;
use App\Models\Category;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\CourseTimeline;
use App\Models\Media;
use function foo\func;
use Illuminate\Support\Facades\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCoursesRequest;
use App\Http\Requests\Admin\UpdateCoursesRequest;
use App\Http\Controllers\Traits\FileUploadTrait;
use Yajra\DataTables\Facades\DataTables;
use App\Helpers\CustomHelper;
use App\Models\{Assignment, courseAssignment, CourseAssignmentToUser, CourseFeedback, CourseModuleWeightage, Department, LiveSession};
use App\Models\Stripe\SubscribeCourse;
use App\Jobs\SendEmailJob;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use DB;
use Maatwebsite\Excel\Facades\Excel;
use Session;
use App\Exports\CourseAssignmentReportExport;
use App\Notifications\Backend\CourseNotification;
use App\Services\NotificationSettingsService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CoursesController extends Controller
{
    use FileUploadTrait;

    /**
     * Display a listing of Course.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (!Gate::allows('course_access')) {
            return abort(401);
        }

        $teachers = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 2);
        })->get()->pluck('name', 'id');

        $categories = Category::where('status', '=', 1)->pluck('name', 'id');

        return view('backend.courses.index', compact('teachers', 'categories'));
    }
    public function cmsCourse()
    {
        if (!Gate::allows('course_access')) {
            return abort(401);
        }

        return view('backend.courses.cms-course-list');
    }

    public function getCmsData(Request $request)
    {
        $has_view = false;
        $has_delete = false;
        $has_edit = false;
        $courses = "";

        if (request('show_deleted') == 1) {
            if (!Gate::allows('course_delete')) {
                return abort(401);
            }
            $courses = Course::query()->onlyTrashed()
                // ->whereHas('category')
                ->ofTeacher()->orderBy('created_at', 'desc');
        } elseif (request('teacher_id') != "") {
            $id = request('teacher_id');
            $courses = Course::query()->ofTeacher()
                // ->whereHas('category')
                ->whereHas('teachers', function ($q) use ($id) {
                    $q->where('course_user.user_id', '=', $id);
                })->orderBy('created_at', 'desc');
        } elseif (request('cat_id') != "") {
            $id = request('cat_id');
            $courses = Course::query()->ofTeacher()
                // ->whereHas('category')
                ->where('category_id', '=', $id)->orderBy('created_at', 'desc');
        } else {
            $courses = Course::query()->ofTeacher()
                // ->whereHas('category')
                ->orderBy('created_at', 'desc');
        }

        $courses = Course::where('cms', 1)->get();


        if (auth()->user()->can('course_view')) {
            $has_view = true;
        }
        if (auth()->user()->can('course_edit')) {
            $has_edit = true;
        }
        if (auth()->user()->can('course_delete')) {
            $has_delete = true;
        }

        return DataTables::of($courses)
            ->addIndexColumn()
            ->addColumn('actions', function ($q) use ($has_view, $has_edit, $has_delete, $request) {
                $view = "";
                $edit = "";
                $delete = "";
                if ($request->show_deleted == 1) {
                    return view('backend.datatable.action-trashed')->with(['route_label' => 'admin.courses', 'label' => 'id', 'value' => $q->id]);
                }
                if ($has_view) {
                    $view = view('backend.datatable.action-view')
                        ->with(['route' => route('admin.courses.show', ['course' => $q->id])])->render();
                }
                if ($has_edit) {
                    $edit = view('backend.datatable.action-edit')
                        ->with(['route' => route('admin.courses.edit', ['course' => $q->id])])
                        ->render();
                    $view .= $edit;
                }

                if ($has_delete && $q->published != 1) {
                    $delete = view('backend.datatable.action-delete')
                        ->with(['route' => route('admin.courses.destroy', ['course' => $q->id])])
                        ->render();
                    $view .= $delete;
                }
                if ($q->published == 1) {
                    $type = 'action-unpublish';
                } else {
                    $type = 'action-publish';
                }

                $view .= view('backend.datatable.' . $type)
                    ->with(['route' => route('admin.courses.publish', ['id' => $q->id])])->render();
                return $view;
            })
            ->addColumn('status', function ($q) {

    // Expired (only if published)
    if ($q->published == 1 && $q->expire_at && \Carbon\Carbon::parse($q->expire_at)->isPast()) {
        return "<p class='pill-expired'>Expired</p>";
    }

    // Published
    if ($q->published == 1) {
        return "<p class='pill-publish'>Published</p>";
    }

    // Unpublished (-1)
    if ($q->published == -1) {
        return "<p class='pill-unpublish'>Unpublished</p>";
    }

    // Draft (0)
    return "<p class='pill-draft'>Draft</p>";
})
            ->addColumn('teachers', function ($q) {
                $teachers = "";
                foreach ($q->teachers as $singleTeachers) {
                    $teachers .= '<span class="badge badge-info">' . $singleTeachers->name . ' </span>';
                }
                return $teachers;
            })
            ->addColumn('lessons', function ($q) {
                $lesson = '<a href="' . route('admin.lessons.create', ['course_id' => $q->id]) . '" class="btn btn-success mb-1"><i class="fa fa-plus-circle"></i></a>  <a href="' . route('admin.lessons.index', ['course_id' => $q->id]) . '" class="btn mb-1 btn-warning text-white"><i class="fa fa-arrow-circle-right"></a>';
                return $lesson;
            })
            ->addColumn('tests', function ($q) {
                $lesson = '<a href="' . route('admin.tests.create', ['course_id' => $q->id]) . '" class="btn btn-success mb-1"><i class="fa fa-plus-circle"></i></a>  <a href="' . route('admin.tests.index', ['course_id' => $q->id]) . '" class="btn mb-1 btn-warning text-white"><i class="fa fa-arrow-circle-right"></a>';
                return $lesson;
            })
            ->editColumn('course_image', function ($q) {
                return ($q->course_image != null) ? '<img height="50px" src="' . asset('storage/uploads/' . $q->course_image) . '">' : 'N/A';
            })
            ->addColumn('qr_code', function ($q) {
                return QrCode::size(80)->generate(url('register/course/' . $q->id));
            })
            
            ->editColumn('price', function ($q) {
                if ($q->free == 1) {
                    return trans('labels.backend.courses.fields.free');
                }
                return $q->price;
            })

            ->editColumn('total_students_enrolled', function ($q) {

                return '<a class="badge badge-info" href="' . route('admin.enrolled_student', ['course_id' => $q->id]) . '"> View all (' . CustomHelper::totalEnrolled($q->id) . ') </a>';
            })
            ->addColumn('department', function ($q) {
                return $q->getDepartment($q->department_id);
            })
            ->addColumn('category', function ($q) {
                return $q->category->name;
            })
              ->addColumn('price', function ($course) {
    if ($course->is_paid) {
        return '<span class="badge badge-danger">$' . $course->price . '</span>';
    } else {
        return '<span class="badge badge-success">Free</span>';
    }
})
->rawColumns(['price'])
            ->rawColumns(['teachers', 'department', 'total_students_enrolled', 'tests', 'lessons', 'course_image', 'actions', 'status'])
            ->make();
    }

    /**
     * Display a listing of Courses via ajax DataTable.
     *
     * @return \Illuminate\Http\Response
     */
    public function getData(Request $request)
    {
        $has_view = false;
        $has_delete = false;
        $has_edit = false;

        $courses = Course::query();

        if (request('show_deleted') == 1) {
            if (!Gate::allows('course_delete')) {
                return abort(401);
            }
            $courses = $courses->onlyTrashed();
        }

        $courses = $courses->ofTeacher();

        if (request()->filled('teacher_id')) {
            $id = request('teacher_id');
            $courses = $courses->whereHas('teachers', function ($q) use ($id) {
                $q->where('course_user.user_id', '=', $id);
            });
        }

        if (request()->filled('cat_id')) {
            $id = request('cat_id');
            $courses = $courses->where('category_id', '=', $id);
        }

        if (request()->filled('status')) {
            if (request('status') === 'published') {
                $courses = $courses->where('published', '=', 1);
            } elseif (request('status') === 'draft') {
                $courses = $courses->where('published', '=', 0);
            }
        }

        // Add a deterministic secondary order by primary key. Without it,
        // courses that share the same created_at value (common in seeded
        // and bulk-imported data) can be returned in arbitrary order by
        // MySQL with LIMIT/OFFSET, which makes server-side pagination
        // return overlapping rows — the user sees page 1's records on
        // every subsequent page even though the request reaches the
        // server with the correct start offset. See issue #802.
        $courses = $courses->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        $courses = $courses->with('courseFeedback');
        //dd($courses->get());

        if (null !== (Session::get('setvaluesession'))) {
            if ((Session::get('setvaluesession')) == 2) {
                $courses = $courses->where('course_type', 2);
            } elseif ((Session::get('setvaluesession')) == 3) {
                $courses = $courses->where('course_type', 3);
            }
        }
        // DB::table('courses')->where('id',$course_id)->update(['course_type'=>$course_type]);       

        if (auth()->user()->can('course_view')) {
            $has_view = true;
        }
        if (auth()->user()->can('course_edit')) {
            $has_edit = true;
        }
        if (auth()->user()->can('course_delete')) {
            $has_delete = true;
        }

        return DataTables::of($courses)
            ->addIndexColumn()
           
            ->addColumn('actions', function ($q) use ($has_view, $has_edit, $has_delete, $request) {
        $actions = '<div class="actionbtns"> 
        <div class="dropdown">
                    <button class="btn btn-sm btn-secondary dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fa fa-ellipsis-v"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right">
        
        ';

        if ($request->show_deleted == 1) {
            return view('backend.datatable.action-trashed')->with([
                'route_label' => 'admin.courses',
                'label' => 'id',
                'value' => $q->id,
            ]);
        }

    if ($has_view) {
        $actions .= view('backend.datatable.action-view')
            ->with(['route' => route('admin.courses.show', ['course' => $q->id])])
            ->render();
    }

    if ($has_edit) {
        $actions .= view('backend.datatable.action-edit')
            ->with(['route' => route('admin.courses.edit', ['course' => $q->id])])
            ->render();
    }

    if ($has_delete && $q->published != 1) {
        $actions .= view('backend.datatable.action-delete')
            ->with(['route' => route('admin.courses.destroy', ['course' => $q->id])])
            ->render();
    }

    $type = ($q->published == 1) ? 'action-unpublish' : 'action-publish';

    $actions .= view('backend.datatable.' . $type)
        ->with(['route' => route('admin.courses.publish', ['id' => $q->id])])
        ->render();

    if (!$q->is_online_course) {
        $actions .= view('backend.datatable.copy-offline-link')
            ->with(['route' => route('coursePreview', ['slug' => $q->slug])])
            ->render();
    }

    $actions .= '</div></div></div>';

    // Wrap all actions in dropdown
    return $actions;
})
            ->addColumn('teachers', function ($q) {
                // The course_user pivot stores every facilitator attached
                // to a course. Historically this was filtered to role='teacher'
                // only, but when a non-administrator creates a course the
                // store flow attaches the creator (e.g. a custom admin role)
                // as the facilitator. Filtering by hasRole('teacher') then
                // produced an empty column for those courses. We now show
                // every attached user that is NOT a student, which covers
                // teachers, administrators and custom admin roles.
                $names = [];
                foreach ($q->teachers as $facilitator) {
                    if ($facilitator->hasRole('student')) {
                        continue;
                    }
                    $names[] = '<span class="text-dark">' . e($facilitator->name) . '</span>';
                }
                return implode(' ', $names);
            })
            // ->addColumn('lessons', function ($q) {
            //     $lesson = '<a href="' . route('admin.lessons.create', ['course_id' => $q->id]) . '" class="btn btn-success mb-1"><i class="fa fa-plus-circle"></i></a>  <a href="' . route('admin.lessons.index', ['course_id' => $q->id]) . '" class="btn mb-1 btn-warning text-white"><i class="fa fa-arrow-circle-right"></a>';
            //     return $lesson;
            // })
            ->addColumn('lessons', function ($q) {
    // Lessons (modules) only apply to E-Learning (Online) courses.
    // Live-Online and Live-Classroom (E-Live) courses are delivered via
    // live sessions and do not support lesson creation, so the "Create"
    // action is hidden for those types and only "View" remains visible.
    $isELearning = ($q->is_online === 'Online' || empty($q->is_online));
    $createBtn = $isELearning
        ? '<a class="createbtn" href="' . route('admin.lessons.create', ['course_id' => $q->id]) . '">
                Create
                   <!-- <i class="fa fa-plus-circle" aria-hidden="true" style="font-size:20px"></i> -->
                </a>'
        : '';

    $dropdown = '
            <div class="">
                ' . $createBtn . '
                <a class="viewbtn" href="' . route('admin.lessons.index', ['course_id' => $q->id]) . '">
                View
                   <!-- <i class="fa fa-eye" aria-hidden="true" style="font-size:18px margin-bottom:-3px"></i> -->
                </a>
            </div>
        ';
    return $dropdown;
})
            // ->addColumn('tests', function ($q) {
            //     $total_tests = $q->total_tests_published()->count();

            //     $lesson = '';
            //     if($total_tests == 0) {
            //         $lesson = '<a href="' . route('admin.tests.create', ['course_id' => $q->id]) . '" class="btn btn-success mb-1"><i class="fa fa-plus-circle"></i>   </a>';
            //     } else {
            //         $lesson .=  '<a href="' . route('admin.tests.index', ['course_id' => $q->id]) . '" class="btn mb-1 btn-warning text-white"> <span class=""> '. $total_tests. '</span> <i class="fa fa-arrow-circle-right"></a>';
            //     }
                
            //     return $lesson;
            // })
            ->addColumn('tests', function ($q) {
    $total_tests = $q->total_tests_published()->count();

   if ($total_tests == 0) {
        return '<a class="btn2" href="' . route('admin.tests.create', ['course_id' => $q->id]) . '">
            <!--  <i class="fa fa-plus-square" aria-hidden="true" style="font-size:20px;margin-bottom:-3px"></i> --> 
                   Add Test
                   
                </a>';
    } else {
        return '<a class="btn2" href="' . route('admin.tests.index', ['course_id' => $q->id]) . '">
                  
                   (' . $total_tests . ') 
                   <span >View Tests</span>
                  <!-- <i class="fa fa-eye ml-1" aria-hidden="true" style="font-size:13px;margin-bottom:-1px"></i>  -->
                </a>';
    }
})

            ->editColumn('course_image', function ($q) {
                return ($q->course_image != null) ? '<img height="50px" src="' . asset('storage/uploads/' . $q->course_image) . '">' : 'N/A';
            })
            // ->addColumn('qr_code', function ($q) {
            //     return QrCode::size(80)->generate(url('register/course/' . $q->id));
            // })
          ->addColumn('qr_code', function ($q) {
    $modalId = 'qrModal_' . $q->id;
    $qrCodeHtml = \QrCode::size(200)->generate(url('register/course/' . $q->id));

    $html = '
        <a href="javascript:void(0);" data-toggle="modal" data-target="#' . $modalId . '">
            <i class="fa fa-qrcode" style="font-size:20px;color:#3c4085"></i>
        </a>

        <!-- Modal -->
        <div class="modal fade" id="' . $modalId . '" tabindex="-1" role="dialog" aria-labelledby="qrModalLabel_' . $q->id . '" aria-hidden="true">
            <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="qrModalLabel_' . $q->id . '">QR Code</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body text-center">
                        ' . $qrCodeHtml . '
                        <p class="mt-2 small text-muted">Scan to open course link</p>
                    </div>
                </div>
            </div>
        </div>';

    return $html;
})
            ->addColumn('status', function ($q) {

    // Expired (if published and expire date passed)
    if (
        $q->published == 1 &&
        $q->expire_at &&
        \Carbon\Carbon::parse($q->expire_at)->isPast()
    ) {
        $text = "<p class='pill-expired'>Expired</p>";
    }
    // Published
    elseif ($q->published == 1) {
        $text = "<p class='pill-publish'>Published</p>";
    }
    // Draft
    elseif ($q->published == 0) {
        $text = "<p class='pill-draft'>Draft</p>";
    }
    // Unpublished (-1)
    else {
        $text = "<p class='pill-unpublish'>Unpublished</p>";
    }

    if (auth()->user()->isAdmin()) {
        $text .= ($q->featured == 1) ? "<p class='bg-warning text-white p-1'>Featured</p>" : "";
        $text .= ($q->trending == 1) ? "<p class='bg-success text-white p-1'>Trending</p>" : "";
        $text .= ($q->popular == 1) ? "<p class='bg-primary text-white p-1'>Popular</p>" : "";
    }

    return $text;
})
            ->addColumn('start_date', function ($q) {
    if (empty($q->start_date)) {
        return '-';
    }

    return \Carbon\Carbon::parse($q->start_date)
        ->format(config('app.date_format'));
})

->addColumn('expiry_date', function ($q) {

    if (empty($q->expire_at)) {
        return '-';
    }

    $expiry = \Carbon\Carbon::parse($q->expire_at);
    $formatted = $expiry->format(config('app.date_format'));

    if ($expiry->isPast()) {
        return '<span class="badge badge-danger">'.$formatted.'</span>';
    }

    return '<span class="badge badge-success">'.$formatted.'</span>';
})
            ->editColumn('price', function ($q) {
                if ($q->free == 1) {
                    return trans('labels.backend.courses.fields.free');
                }
                return $q->price;
            })
            ->addColumn('duration', function ($q) {
                return $q->course_all_lesson_duration;
            })
            ->addColumn('assignment', function ($q) {
                //$total_tests = $q->total_tests_published()->count();
                return $q->assesmentLink;
            })
            ->addColumn('total_students_enrolled', function ($q) {

                return '<a class="viewiconbtn"  href="' . route('admin.enrolled_student', ['course_id' => $q->id]) . '"> (' . CustomHelper::totalEnrolled($q->id) . ') <br>   <i class="fa fa-eye ml-1" aria-hidden="true"></i>   </a>';
            })
            ->addColumn('department', function ($q) {
                return $q->getDepartment($q->department_id);
            })
            ->addColumn('category', function ($q) {
                return $q->category->name;
            })
            ->addColumn('feedback', function ($q) {
                if($q->courseFeedback()->count()) {
                    return 'yes';
                } else {
                    return 'no';
                }
                //return '<a class="add-btn" style="padding:7px 20px 11px 20px"  href="' . route('admin.enrolled_student', ['course_id' => $q->id]) . '"> (' . CustomHelper::totalEnrolled($q->id) . ') <i class="fa fa-eye ml-1" aria-hidden="true"></i> </a>';
            })
            ->addColumn('course_type', function ($q) {
                switch ($q->is_online) {
                    case 'Online':
                        return '<span class="badge badge-info">' . __('course_pages.admin_create.course_type_e_learning') . '</span>';
                    case 'Offline':
                        return '<span class="badge badge-warning">' . __('course_pages.admin_create.course_type_live_online') . '</span>';
                    case 'Live-Classroom':
                        return '<span class="badge badge-success">' . __('course_pages.admin_create.course_type_live_classroom') . '</span>';
                    default:
                        return '<span class="badge badge-secondary">-</span>';
                }
            })
            ->rawColumns(['teachers', 'assignment', 'department', 'duration', 'total_students_enrolled', 'tests', 'lessons', 'course_image', 'actions', 'status','qr_code',  'expiry_date', 'course_type'])
            ->make();
    }


    /**
     * Show the form for creating new Course.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (!Gate::allows('course_create')) {
            return abort(401);
        }
        $teachers = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 2);
        })->get()->pluck('name', 'id');

        $internalStudents = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 3)->where('employee_type', 'internal');
        })->get()->pluck('name', 'id')->toArray();

        $externalStudents = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 3)->where('employee_type', 'external');
        })->get()->pluck('name', 'id')->toArray();

        $categories = Category::where('status', '=', 1)->pluck('name', 'id');
        $departments = Department::all();

        $enabledMeetingProviders = $this->meetingProviderOptions();

        $selected_category = request('cat_id');

        return view('backend.courses.create', compact('internalStudents', 'externalStudents', 'teachers', 'categories', 'departments', 'enabledMeetingProviders', 'selected_category'));
    }

    /**
     * Store a newly created Course in storage.
     *
     * @param  \App\Http\Requests\StoreCoursesRequest $request
     * @return \Illuminate\Http\Response
     */

    public function store(StoreCoursesRequest $request)
    {
        //dd($request->all());
        $media = '';
        if (!Gate::allows('course_create')) {
            return abort(401);
        }
        $request->validate([
            'start_date' => $request->course_type === 'Online'
                ? 'nullable|date'
                : 'required|date',

            'expire_at' => $request->course_type === 'Online'
                ? 'nullable|date'
                : 'required|date|after_or_equal:start_date',
             'title' => 'required|string|max:255',
             'category_id' => 'required',
             'course_type' => 'required',
             'course_payment_type' => 'required',
             'teacher_id' => [
                'required',
                'exists:users,id',
                function ($attribute, $value, $fail) {
                    if (
                        \Auth::user()->hasRole('teacher') &&
                        (int) $value !== (int) \Auth::id()
                    ) {
                        $fail('Trainers can only assign courses to themselves.');
                    }
                },
             ],
             'final_assessment_max_attempts' => 'nullable|integer|min:1|max:999',
             'price' => $request->course_payment_type === 'Paid' ? 'required|numeric|min:1' : 'nullable|numeric'
        ]);

        $this->validateMeetingProvider($request);

        if ($request->course_type === 'Offline') {
            $teacherId = \Auth::user()->isAdmin()
                ? $request->input('teacher_id')
                : \Auth::user()->id;
            $teachers = array_filter([$teacherId]);

            $this->validateLiveCourseTrainerSchedule($request, $teachers);
        }
        DB::beginTransaction();

        try {

            if (\Illuminate\Support\Facades\Request::hasFile('video_file')) {
                $file = \Illuminate\Support\Facades\Request::file('video_file');
                $filename = time() . '-' . $file->getClientOriginalName();
                $path = public_path() . '/storage/uploads/';
                $filename = strtolower($filename);
                // $file->move($path, $filename);

                $video_id = strtolower($filename);
                $url = asset('storage/uploads/' . $filename);
                //dd("1");
            }
            if (isset($request->video_file) && !empty($request->video_file)) {
                $filename =  $request->video_file;
                //dd("2");
            } else {
                $filename = time();
                 //dd("3");
            }
            // dd([$request->video_file, $filename]);

            $departments = Department::all();
            $request->all();
            //dd($request->all());

            
            $storage = config('filesystems.default');
            if( $storage == 'local') {
                $request = $this->saveFiles($request);
            } else {
                $request = $this->saveFiles_s3($request);
            }

            $slug = "";
            if (($request->slug == "") || $request->slug == null) {
                $slug = Str::slug($request->title);
            } elseif ($request->slug != null) {
                $slug = $request->slug;
            }

            $uniqueId = uniqid();

            $request->merge([
                'include_in_kpi' => $request->boolean('include_in_kpi', true),
                'final_assessment_max_attempts' => $request->filled('final_assessment_max_attempts')
                    ? (int) $request->input('final_assessment_max_attempts')
                    : null,
            ]);

            if ($request->course_type !== 'Offline') {
                $request->merge([
                    'meeting_provider' => null,
                    'meeting_id'       => null,
                    'meeting_join_url' => null,
                    'meeting_host_url' => null,
                    'meeting_start_at' => null,
                    'meeting_duration' => null,
                    'meeting_timezone' => null,
                ]);
            }

            $course = Course::create($request->all());

            $course->slug = $uniqueId . '-' . $slug;
            $course->department_id = $request->department_id;
            $course->cms = $request->cms;
            $course->marks_required = $request->marks_required;
            $course->course_code = $request->course_code;
            $course->arabic_title = $request->arabic_title ?? null;
            $course->course_lang = $request->course_lang ?? 'english';
            $course->is_online = $request->course_type ?? 'Online';

            $course->current_step = 'course-added';

            $course->temp_id = $uniqueId;
            $course->save();

            // Course created notification
            try {
                $notificationSettings = app(NotificationSettingsService::class);
                if ($notificationSettings->shouldNotify('courses', 'course_created', 'email')) {
                    CourseNotification::sendCourseCreatedEmail(\Auth::user(), $course);
                    CourseNotification::createCourseCreatedBell(\Auth::user(), $course);
                }
            } catch (\Exception $e) {
                \Log::error('Failed to send course created notification: ' . $e->getMessage());
            }

            $course_id = $course->id;

            $course_type = 0; // all courses are set to zero
            if (null !== (Session::get('setvaluesession'))) {
                if ((Session::get('setvaluesession')) == 2) {
                    $course_type = 2;
                } elseif ((Session::get('setvaluesession')) == 3) {
                    $course_type = 3;
                }
            }

            DB::table('courses')->where('id', $course_id)->update(['course_type' => $course_type]);

            //Saving  videos
            if ($request->media_type != "") {
                $model_type = Course::class;
                $model_id = $course->id;
                $size = 0;
                $media = '';
                $url = '';
                $video_id = '';
                $name = $course->title . ' - video';

                if (($request->media_type == 'youtube') || ($request->media_type == 'vimeo')) {
                    $video = $request->video;
                    $url = $video;
                    $video_id = array_last(explode('/', $request->video));
                    $media = Media::where('url', $video_id)
                        ->where('type', '=', $request->media_type)
                        ->where('model_type', '=', 'App\Models\Course')
                        ->where('model_id', '=', $course->id)
                        ->first();
                    $size = 0;
                } elseif ($request->media_type == 'upload') {

                    if ($filename != null) {

                        $media = Media::where('type', '=', $request->media_type)
                            ->where('model_type', '=', 'App\Models\Course')
                            ->where('model_id', '=', $course->id)
                            ->first();

                        if ($media == null) {
                            $media = new Media();
                        }
                        $filename = $request->video_file;
                        $media->model_type = $model_type;
                        $media->model_id = $model_id;
                        $media->name = $name;
                        $media->url = url('storage/uploads/' . $request->video_file);
                        // dd($request->video_file);
                        $media->type = $request->media_type;
                        $media->file_name = $request->video_file;
                        $media->size = 0;
                        $media->save();
                    }
                    // dd($filename);
                    $url = asset('storage/uploads/' . $filename);
                    $media = Media::where('url', $filename)
                        ->where('type', '=', $request->media_type)
                        ->where('model_type', '=', 'App\Models\Course')
                        ->where('model_id', '=', $course->id)
                        ->first();

                    if ($request->video_subtitle && $request->video_subtitle != null) {
                        $subtitle_id = $request->video_subtitle;
                        //var_dump($subtitle_id);
                        $subtitle_url = asset('storage/uploads/' . $subtitle_id);

                        $subtitle = Media::where('url', $subtitle_id)
                            ->where('type', '=', 'subtitle')
                            ->where('model_type', '=', 'App\Models\Course')
                            ->where('model_id', '=', $course->id)
                            ->first();
                        if ($subtitle == null) {
                            $subtitle = new Media();
                            $subtitle->model_type = $model_type;
                            $subtitle->model_id = $model_id;
                            $subtitle->name = $name . ' - subtitle';
                            $subtitle->url = $subtitle_url;
                            $subtitle->type = 'subtitle';
                            $subtitle->file_name = $subtitle_id;
                            $subtitle->size = 0;
                            $subtitle->save();
                        }
                    }
                } elseif ($request->media_type == 'embed') {
                    $url = $request->video;
                    $filename = $course->title . ' - video';
                }

                if ($media == null) {
                    //var_dump([$video_id, $filename]);
                    $media = new Media();
                }
                if ($media) {
                    $media->model_type = $model_type;
                    $media->model_id = $model_id;
                    $media->name = $name;
                    $media->url = $url;
                    $media->type = $request->media_type;
                    $media->file_name = (empty($video_id) ? $filename : $video_id);
                    $media->size = 0;
                    //dd($media);
                    $media->save();
                }
            }




            if ((int)$request->price == 0) {
                $course->price = null;
                $course->save();
            }

            //save course weitage

            $course_module_weight = $request->course_module_weight ?? [];
            $last_module_array = $request->course_module_inc ?? ['QuestionModule'];
            $course->is_paid = $request->course_payment_type === 'Paid' ? 1 : 0;
$course->price = $request->course_payment_type === 'Paid' ? $request->price : null;

            //dd($last_module_array);

            $last_module = end($last_module_array);

            CourseModuleWeightage::create([
                'course_id' => $course->id,
                'minimun_qualify_marks' => $request->marks_required ?? 100,
                'weightage' => [
                    'LessonModule'   => isset($course_module_weight['LessonModule']) ? (int)$course_module_weight['LessonModule'] : 0,
                    'QuestionModule' => isset($course_module_weight['QuestionModule']) ? (int)$course_module_weight['QuestionModule'] : 0,
                    'FeedbackModule' => isset($course_module_weight['FeedbackModule']) ? (int)$course_module_weight['FeedbackModule'] : 0,
                ],
                'module_included' => $last_module_array,
                'last_module' => $last_module,
            ]);

            //dd("jj");

$teacherId = \Auth::user()->isAdmin()
    ? $request->input('teacher_id')
    : \Auth::user()->id;

$teachers = [$teacherId];

            $course->teachers()->sync($teachers);

            $internalStudents = (array) $request->input('internalStudents', []);
            $externalStudents = (array) $request->input('externalStudents', []);

            //dd($internalStudents, $externalStudents);

            $students = array_values(array_unique(array_filter(array_merge(
                $internalStudents,
                $externalStudents
            ))));
            $course->students()->sync($students);
            // Auto subscribe into courses
            foreach ($students as $id) {
                $subscription = SubscribeCourse::updateOrCreate(
                    [
                        'user_id' => $id,
                        'course_id' => $course->id,
                    ],
                    [
                        'status' => 1,
                    ]
                );

                if ($subscription->wasRecentlyCreated && ($student = User::find($id))) {
                    CourseNotification::createCourseEnrollmentBell($student, $course);
                }
            }
            $internalStudents = \App\Models\Auth\User::whereHas('roles', function ($q) {
                $q->where('role_id', 3)->where('employee_type', 'internal');
            })->get()->pluck('name', 'id');

            if ($request->course_type == 'Online') {
                $redirect_url = route('admin.lessons.create') .
                    '?course_id=' . $course->id .
                    '&course_creation_wizard=1';
            } else {
                $redirect_url = route('admin.test_questions.create') .
                    '?course_id=' . $course->id .
                    '&course_creation_wizard=1';
            }

            if ($request->meeting_provider && $request->course_type === 'Offline') {
                // Generate live sessions if schedule_type is set
                if ($request->schedule_type && in_array($request->schedule_type, ['daily', 'weekly', 'custom'])) {
                    $course->schedule_type = $request->schedule_type;
                    if ($request->schedule_type === 'weekly') {
                        $course->schedule_days = $request->weekly_days;
                    }
                    $course->save();

                    $failedCount = $this->generateLiveSessions($course, $request);

                    if ($failedCount > 0) {
                        \Session::flash('flash_danger', "Course saved, but {$failedCount} session(s) failed to create meeting links. Please check your {$request->meeting_provider} credentials in External Apps settings. You can regenerate missing links from the course edit page.");
                    }

                    // Send meeting invites to students for courses with sessions
                    if ($course->liveSessions()->whereNotNull('meeting_link')->count() > 0) {
                        $this->sendMeetingInviteToStudents($course, $students);
                    }
                } else {
                    // Original single-meeting flow
                    $meetingData = $this->createMeetingViaModule(
                        $request->meeting_provider, $request, $course
                    );
                    if ($meetingData) {
                        $course->fill($meetingData)->save();
                        $this->sendMeetingInviteToStudents($course, $students);
                    } else {
                        \Session::flash('flash_danger', 'Course saved successfully, but the meeting provider ('.$request->meeting_provider.') failed to create the meeting. Please verify that your credentials are correct and have the required scopes (e.g. meeting:write:admin for Zoom).');
                    }
                }
            }

            // Trainer assigned notification
            try {
                $notificationSettings = app(NotificationSettingsService::class);
                if ($notificationSettings->shouldNotify('trainers', 'trainer_assigned', 'email')) {
                    foreach ($teachers as $teacherId) {
                        if ($teacherId != \Auth::id()) {
                            $trainer = User::find($teacherId);
                            if ($trainer) {
                                CourseNotification::sendTrainerAssignedEmail($trainer, $course, \Auth::user());
                                CourseNotification::createTrainerAssignedBell($trainer, $course, \Auth::user());
                            }
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Failed to send trainer assigned notification: ' . $e->getMessage());
            }

            
            //dd($redirect_url);
            
            DB::commit();

            return response()->json(['status' => 'success', 'temp_id' => $uniqueId, 'course_id' => $course->id, 'redirect_url' =>  $redirect_url, 'clientmsg' => 'Added successfully']);

        } catch (Exception $e) {

           DB::rollBack();
           return response()->json(['status' => 'error', 'clientmsg' => $e->getMessage()]);
        }
        

    }


    // public function add_std(){
    //        dd('ho');
    // }


    /**
     * Show the form for editing Course.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        if (!Gate::allows('course_edit')) {
            return abort(401);
        }
        $teachers = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 2);
        })->get()->pluck('name', 'id');
        $categories = Category::where('status', '=', 1)->pluck('name', 'id');
        $departments = Department::all();

        $internalStudents = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 3)->where('employee_type', 'internal');
        })->get()->pluck('name', 'id')->toArray();

        $externalStudents = \App\Models\Auth\User::whereHas('roles', function ($q) {
            $q->where('role_id', 3)->where('employee_type', 'external');
        })->get()->pluck('name', 'id')->toArray();

        $already_assigned_internal_users = SubscribeCourse::where('course_id', $id)->get()->pluck('user_id');

        $course = Course::with('latestModuleWeightage')->findOrFail($id);
        //dd($course);

        $enabledMeetingProviders = $this->meetingProviderOptions();

        return view('backend.courses.edit', compact('already_assigned_internal_users', 'internalStudents', 'externalStudents', 'course', 'teachers', 'categories', 'departments', 'enabledMeetingProviders'));
    }

    /**
     * Update Course in storage.
     *
     * @param  \App\Http\Requests\UpdateCoursesRequest $request
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateCoursesRequest $request, $id)
    {
        
        if (!Gate::allows('course_edit')) {
            return abort(401);
        }
        $course = Course::findOrFail($id);

        $this->validateMeetingProvider($request);

        $teacherId = \Auth::user()->isAdmin()
            ? $request->input('teacher_id', optional($course->teachers->first())->id)
            : \Auth::user()->id;
        $teachers = array_filter([$teacherId]);

        if ($request->course_type === 'Offline' && ! $request->filled('meeting_provider') && $course->meeting_provider) {
            $request->merge([
                'meeting_provider' => $course->meeting_provider,
            ]);
        }

        if ($request->course_type !== 'Online') {
            $request->validate([
                'start_date' => 'required|date',
                'expire_at'  => 'required|date|after_or_equal:start_date',
                'final_assessment_max_attempts' => 'nullable|integer|min:1|max:999',
            ]);
        } else {
            $request->validate([
                'start_date' => 'nullable|date',
                'expire_at'  => 'nullable|date|after_or_equal:start_date',
                'final_assessment_max_attempts' => 'nullable|integer|min:1|max:999',
            ]);
        }

        $course->course_lang = $request->course_lang ?? 'english';

        $slug = "";
        if (($request->slug == "") || $request->slug == null) {
            $slug = Str::slug($request->title);
        } elseif ($request->slug != null) {
            $slug = $request->slug;
        }

        $slug_lesson = Course::where('slug', '=', $slug)->where('id', '!=', $course->id)->first();
        if ($slug_lesson != null) {
            return back()->withFlashDanger(__('alerts.backend.general.slug_exist'));
        }

        if ($request->course_type === 'Offline') {
            if (empty($teachers)) {
                $teachers = $course->teachers->pluck('id')->toArray();
            }

            try {
                $this->validateLiveCourseTrainerSchedule($request, $teachers, $course->id);
            } catch (ValidationException $e) {
                $message = collect($e->errors())->flatten()->first()
                    ?: 'Trainer schedule overlaps with another session.';

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'status' => 'error',
                        'clientmsg' => $message,
                        'errors' => $e->errors(),
                    ], 422);
                }

                return back()
                    ->withErrors($e->errors())
                    ->withInput()
                    ->withFlashDanger($message);
            }
        }



        $storage = config('filesystems.default');
        if( $storage == 'local') {
            $request = $this->saveFiles($request);
        } else {
            $request = $this->saveFiles_s3($request);
        }

        //Saving  videos
        if ($request->media_type != "" || $request->media_type  != null) {
            if ($course->mediavideo) {
                $course->mediavideo->delete();
            }
            $model_type = Course::class;
            $model_id = $course->id;
            $size = 0;
            $media = '';
            $url = '';
            $video_id = '';
            $name = $course->title . ' - video';
            $media = $course->mediavideo;
            if ($media == "") {
                $media = new  Media();
            }
            if ($request->media_type != 'upload') {
                if (($request->media_type == 'youtube') || ($request->media_type == 'vimeo')) {
                    $video = $request->video;
                    $url = $video;
                    $video_id = array_last(explode('/', $request->video));
                    $size = 0;
                } elseif ($request->media_type == 'embed') {
                    $url = $request->video;
                    $filename = $course->title . ' - video';
                }
                $media->model_type = $model_type;
                $media->model_id = $model_id;
                $media->name = $name;
                $media->url = $url;
                $media->type = $request->media_type;
                $media->file_name = $video_id;
                $media->size = 0;
                $media->save();
            }

            if ($request->media_type == 'upload') {


                if ($request->video_file != null) {
                    $media = Media::where('type', '=', $request->media_type)
                        ->where('model_type', '=', 'App\Models\Course')
                        ->where('model_id', '=', $course->id)
                        ->first();

                    if ($media == null) {
                        $media = new Media();
                    }
                    $media->model_type = $model_type;
                    $media->model_id = $model_id;
                    $media->name = $name;
                    $media->url = url('storage/uploads/' . $request->video_file);
                    $media->type = $request->media_type;
                    $media->file_name = $request->video_file;
                    $media->size = 0;
                    $media->save();
                }
            }
        }

        //dd( $course, $request->all());

        if ($request->course_type !== 'Offline') {
            $request->merge([
                'meeting_provider' => null,
                'meeting_id'       => null,
                'meeting_join_url' => null,
                'meeting_host_url' => null,
                'meeting_start_at' => null,
                'meeting_duration' => null,
                'meeting_timezone' => null,
                'include_in_kpi' => $request->boolean('include_in_kpi', true),
                'final_assessment_max_attempts' => $request->filled('final_assessment_max_attempts')
                    ? (int) $request->input('final_assessment_max_attempts')
                    : null,
            ]);
        } else {
            $request->merge([
                'include_in_kpi' => $request->boolean('include_in_kpi', true),
                'final_assessment_max_attempts' => $request->filled('final_assessment_max_attempts')
                    ? (int) $request->input('final_assessment_max_attempts')
                    : null,
            ]);
        }
        
        $course->update($request->all());

        $course->teachers()->sync($teachers);

        if (\Auth::user()->isAdmin() && ($request->has('internalStudents') || $request->has('externalStudents'))) {
            $internalStudents = (array)$request->input('internalStudents', []);
            $externalStudents = (array)$request->input('externalStudents', []);
            $students = array_values(array_unique(array_filter(array_merge($internalStudents, $externalStudents))));

            $course->students()->sync($students);

            foreach ($students as $studentId) {
                $subscription = SubscribeCourse::updateOrCreate(
                    [
                        'user_id' => $studentId,
                        'course_id' => $course->id,
                    ],
                    [
                        'status' => 1,
                    ]
                );

                if ($subscription->wasRecentlyCreated && ($student = User::find($studentId))) {
                    CourseNotification::createCourseEnrollmentBell($student, $course);
                }
            }
        }
        
        $course->is_online = $request->course_type ?? 'Online';

        // Handle live session scheduling on update
        if ($request->course_type === 'Offline' && $request->schedule_type && in_array($request->schedule_type, ['daily', 'weekly', 'custom'])) {
            if (!$request->filled('meeting_provider') && $course->meeting_provider) {
                $request->merge(['meeting_provider' => $course->meeting_provider]);
            }

            $course->schedule_type = $request->schedule_type;
            if ($request->schedule_type === 'weekly') {
                $course->schedule_days = $request->weekly_days;
            } else {
                $course->schedule_days = null;
            }
            $course->save();

            $failedCount = $this->generateLiveSessions($course, $request);

            if ($failedCount > 0) {
                \Session::flash('flash_danger', "Course updated, but {$failedCount} session(s) failed to create meeting links. Please check your {$request->meeting_provider} credentials in External Apps settings. You can regenerate missing links using the button below.");
            }
        } elseif ($request->course_type !== 'Offline') {
            $course->liveSessions()->delete();
            $course->forceFill([
                'schedule_type' => null,
                'schedule_days' => null,
                'last_session_date' => null,
            ])->save();
        }

        if (($request->slug == "") || $request->slug == null) {
            $course->slug = Str::slug($request->title);
            $course->save();
        }
        if ((int)$request->price == 0) {
            $course->price = null;
            $course->save();
        }
        $next_btn = $request->submit_btn;
        //dd($next_btn);

        if($course->published == 1) {
             return redirect()->route('admin.courses.index')->withFlashSuccess(trans('alerts.backend.general.updated'));
        }

        if($next_btn == 'Save As Draft') {
            return redirect()->route('admin.courses.index')->withFlashSuccess(trans('alerts.backend.general.updated'));
            //dd("hh");
        } else {

            if($course->current_step == 'course-added') {
                if ($request->course_type === 'Online') {
                    return redirect()
                        ->route('admin.lessons.create', ['course_id' => $course->id])
                        ->withFlashSuccess(trans('alerts.backend.general.updated'));
                } 
                
                
                return redirect()
                    ->route('admin.test_questions.create', ['course_id' => $course->id])
                    ->withFlashSuccess(trans('alerts.backend.general.updated'));
            }

            if($course->current_step == 'lesson-added') {
                return redirect()
                    ->route('admin.test_questions.create', ['course_id' => $course->id])
                    ->withFlashSuccess(trans('alerts.backend.general.updated'));
            }
                
            if($course->current_step == 'question-added') {
                //course-feedback-create
                return redirect()
                    ->route('admin.feedback.create_course_feedback', ['course_id' => $course->id])
                    ->withFlashSuccess(trans('alerts.backend.general.updated'));
            }

        }

    }


    /**
     * Display Course.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (!Gate::allows('course_view')) {
            return abort(401);
        }
        $teachers = User::get()->pluck('name', 'id');
        $lessons = \App\Models\Lesson::where('course_id', $id)->get();
        $tests = \App\Models\Test::where('course_id', $id)->get();

        $course = Course::findOrFail($id);
        $courseTimeline = $course->courseTimeline()->orderBy('sequence', 'asc')->get();

        return view('backend.courses.show', compact('course', 'lessons', 'tests', 'courseTimeline'));
    }


    /**
     * Remove Course from storage.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (!Gate::allows('course_delete')) {
            return abort(401);
        }
        $course = Course::findOrFail($id);
        if ($course->students->count() >= 1) {
            return redirect()->route('admin.courses.index')->withFlashDanger(trans('alerts.backend.general.delete_warning'));
        } else {
            $course->delete();
        }


        return redirect()->route('admin.courses.index')->withFlashSuccess(trans('alerts.backend.general.deleted'));
    }

    /**
     * Delete all selected Course at once.
     *
     * @param Request $request
     */


public function bulkAction(Request $request)
{
    if (!Gate::allows('course_edit')) {
        return response()->json([
            'message' => 'You are not authorized to modify courses.'
        ], 403);
    }

    $validated = $request->validate([
        'ids' => 'required|array|min:1',
        'ids.*' => 'required|integer|distinct|exists:courses,id',
        'action' => 'required|in:category,publish,draft',
        'category_id' => 'required_if:action,category|nullable|integer|exists:categories,id',
    ]);

    $courses = Course::whereIn('id', $validated['ids'])->get();

    if ($courses->count() !== count(array_unique($validated['ids']))) {
        return response()->json([
            'message' => 'One or more selected courses are unavailable.'
        ], 422);
    }

    $updatedCount = 0;
    $skippedCourses = [];

    if ($validated['action'] === 'category') {

        $category = Category::where('status', 1)
            ->findOrFail($validated['category_id']);

        foreach ($courses as $course) {
            $course->category_id = $category->id;
            $course->save();

            $updatedCount++;
        }

    } elseif ($validated['action'] === 'publish') {

        foreach ($courses as $course) {

            $course->published = 1;
            $course->save();

            $updatedCount++;
        }

    } elseif ($validated['action'] === 'draft') {

        foreach ($courses as $course) {

            $activeEnrollmentCount = SubscribeCourse::where(
                'course_id',
                $course->id
            )->where('status', 1)->count();

            if ($activeEnrollmentCount > 0) {
                $skippedCourses[] = $course->title;
                continue;
            }

            $course->published = -1;
            $course->save();

            $updatedCount++;
        }
    }

    return response()->json([
        'message' => $updatedCount . ' course(s) updated successfully.',
        'updated_count' => $updatedCount,
        'skipped_count' => count($skippedCourses),
        'skipped_courses' => $skippedCourses,
    ]);
}



public function bulkUpdate(Request $request)
{
    if (!Gate::allows('course_edit')) {
        return response()->json([
            'message' => 'You are not authorized to edit courses.'
        ], 403);
    }

    $validated = $request->validate([
        'ids' => 'required|array|min:1',
        'ids.*' => 'required|integer|distinct|exists:courses,id',
        'course_lang' => 'nullable|string|max:50',
        'price' => 'nullable|numeric|min:0',
        'include_in_kpi' => 'nullable|in:0,1',
    ]);

    $updates = [];

    if ($request->filled('course_lang')) {
        $updates['course_lang'] = $validated['course_lang'];
    }

    if ($request->filled('price')) {
        $updates['price'] = $validated['price'];
    }

    if ($request->has('include_in_kpi') &&
        $request->input('include_in_kpi') !== '') {
        $updates['include_in_kpi'] = $validated['include_in_kpi'];
    }

    if (empty($updates)) {
        return response()->json([
            'message' => 'Please provide at least one field to update.'
        ], 422);
    }

    $courses = Course::whereIn('id', $validated['ids'])->get();

    if ($courses->count() !== count(array_unique($validated['ids']))) {
        return response()->json([
            'message' => 'One or more selected courses are unavailable.'
        ], 422);
    }

    foreach ($courses as $course) {
        $course->fill($updates);
        $course->save();
    }

    return response()->json([
        'message' => $courses->count() . ' course(s) updated successfully.',
        'updated_count' => $courses->count(),
    ]);
}

    
/**
 * Delete all selected courses at once.
 */

public function massDestroy(Request $request)
{
    if (!Gate::allows('course_delete')) {
        return response()->json([
            'message' => 'You are not authorized to delete courses.'
        ], 403);
    }

    $validated = $request->validate([
        'ids' => 'required|array|min:1',
        'ids.*' => 'required|integer|distinct|exists:courses,id',
    ]);

    $courses = Course::whereIn('id', $validated['ids'])->get();

    $deletedCount = 0;
    $skippedCourses = [];

    foreach ($courses as $course) {

        // Do not delete courses with enrolled students.
        if ($course->students()->exists()) {
            $skippedCourses[] = $course->title;
            continue;
        }

        $course->delete();

        $deletedCount++;
    }

    $message = $deletedCount > 0
        ? $deletedCount . ' course(s) deleted successfully.'
        : 'No courses were deleted. Selected courses may have enrolled students.';

    return response()->json([
        'message' => $message,
        'deleted_count' => $deletedCount,
        'skipped_count' => count($skippedCourses),
        'skipped_courses' => $skippedCourses,
    ]);
}

    /**
     * Restore Course from storage.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function restore($id)
    {
        if (!Gate::allows('course_delete')) {
            return abort(401);
        }
        $course = Course::onlyTrashed()->findOrFail($id);
        $course->restore();

        return redirect()->route('admin.courses.index')->withFlashSuccess(trans('alerts.backend.general.restored'));
    }

    /**
     * Permanently delete Course from storage.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function perma_del($id)
    {
        if (!Gate::allows('course_delete')) {
            return abort(401);
        }

        // Get the trashed course
        $course = Course::onlyTrashed()->findOrFail($id);

        // Get all lesson IDs for this course
        $lessonIds = Lesson::where('course_id', $id)->pluck('id')->toArray();

        // Get all media for lessons
        $lessonFiles = Media::where('model_type', Lesson::class)
            ->whereIn('model_id', $lessonIds)
            ->get();

        // Delete lesson files from storage
        foreach ($lessonFiles as $lessonFile) {
            $filePath = public_path('storage/uploads/' . $lessonFile->file_name);
            if (File::exists($filePath)) {
                File::delete($filePath);
            }

            $lesson = Lesson::find($lessonFile->model_id);
            if ($lesson && $lesson->lesson_image) {
                $lessonImagePath = public_path('storage/uploads/' . $lesson->lesson_image);
                if (File::exists($lessonImagePath)) {
                    File::delete($lessonImagePath);
                }
            }
        }

        // Delete lesson media records
        Media::where('model_type', Lesson::class)
            ->whereIn('model_id', $lessonIds)
            ->delete();

        // Delete course media if exists
        $courseFile = Media::where('model_type', Course::class)
            ->where('model_id', $id)
            ->first();

        if ($courseFile) {
            $courseFilePath = public_path('storage/uploads/' . $courseFile->file_name);
            if (File::exists($courseFilePath)) {
                File::delete($courseFilePath);
            }
            $courseFile->delete();
        }

        // Delete course image if exists
        if ($course->course_image) {
            $courseImagePath = public_path('storage/uploads/' . $course->course_image);
            if (File::exists($courseImagePath)) {
                File::delete($courseImagePath);
            }
        }

        // Force delete the course and all its lessons
        $course->forceDelete();
        Lesson::where('course_id', $id)->forceDelete();

        return redirect()->route('admin.courses.index')
            ->withFlashSuccess(trans('alerts.backend.general.deleted'));
    }

    /**
     * Permanently save Sequence from storage.
     *
     * @param  Request
     */
    public function saveSequence(Request $request)
    {
        if (!Gate::allows('course_edit')) {
            return abort(401);
        }

        foreach ($request->list as $item) {
            $courseTimeline = CourseTimeline::find($item['id']);
            $courseTimeline->sequence = $item['sequence'];
            $courseTimeline->save();
        }

        return 'success';
    }


    /**
     * Publish / Unpublish courses
     *
     * @param  Request
     */
    public function publish($id)
    {
        if (!Gate::allows('course_edit')) {
            return abort(401);
        }

        $course = Course::findOrFail($id);

        // Prevent unpublishing when active students are enrolled.
        if ($course->published == 1) {
            $activeEnrollmentCount = SubscribeCourse::where('course_id', $course->id)
                ->where('status', 1)
                ->count();

            if ($activeEnrollmentCount > 0) {
                return back()->withFlashDanger(
                    "This course cannot be unpublished because {$activeEnrollmentCount} active student(s) are enrolled. Please review the enrollments before changing the course status."
                );
            }

            $course->published = -1; // Unpublish
        } else {
            $course->published = 1; // Publish
        }

        $course->save();

        return back()->withFlashSuccess(
            trans('alerts.backend.general.updated')
        );
    }

    public function course_detail($course_id, $employee_id)
    {
        return view('backend.courses.employee_course', ['course_id' => $course_id, 'employee_id' => $employee_id]);
    }

    public function get_data_employee_course(Request $request, $course_id, $employee_id)
    {
        $has_view = false;
        $has_delete = false;
        $has_edit = false;
        $teachers = "";



        $teachers = Lesson::query()
            ->select('lessons.*')
            ->where('lessons.course_id', $course_id)
            ->orderBy('lessons.position');


        if (auth()->user()->isAdmin()) {
            $has_view = true;
            $has_edit = true;
            $has_delete = true;
        }
        //$teachers = $teachers->get();
        //dd($teachers);

        return DataTables::of($teachers)
            ->addIndexColumn()
            ->addColumn('actions', function ($q) use ($has_view, $has_edit, $has_delete, $course_id, $request) {
                $view = "";
                $edit = "";
                $delete = "";

                if ($request->show_deleted == 1) {
                    return view('backend.datatable.action-trashed')->with(['route_label' => 'admin.employee', 'label' => 'id', 'value' => $q->id]);
                }

                if ($has_view) {
                    $view = view('backend.datatable.action-view')
                        ->with(['route' => route('admin.employee.course_detail', [$course_id, $q->id])])->render();
                }

                if ($has_edit) {

                    $edit = view('backend.datatable.action-edit')
                        ->with(['route' => route('admin.employee.edit', ['id' => $q->id])])
                        ->render();
                    $view .= $edit;
                }

                if ($has_delete) {

                    $delete = view('backend.datatable.action-delete')
                        ->with(['route' => route('admin.employee.destroy', ['id' => $q->id])])
                        ->render();
                    $view .= $delete;
                }

                //$view .= '<a class="btn btn-warning mb-1" href="' . route('admin.courses.index', ['teacher_id' => $q->id]) . '">' . trans('labels.backend.courses.title') . '</a>';

                return $view;
            })
            ->addColumn('status', function ($q) use ($course_id, $employee_id, $request) {
                $status = CustomHelper::lessonStatusEmployee($q->duration, $q->id, $course_id, $employee_id);
                if ($status == 'Completed') {
                    $status = '<span class="badge badge-success">' . $status . '</span>';
                } elseif ($status == 'In progress') {
                    $status = '<span class="badge badge-info">' . $status . '</span>';
                } else {
                    $status = '<span class="badge badge-warning">' . $status . '</span>';
                }

                return $status;
            })
            ->addColumn('attendance', function ($q) use ($course_id, $employee_id, $request) {
                return CustomHelper::ck_attendance_lesson($course_id, $q->id, $employee_id) ? '<span class="badge badge-success">Present</span>' : '';
            })
            ->addColumn('lesson_start_date', function ($q) use ($course_id, $employee_id, $request) {
                $lesson_data = CustomHelper::getLessonDetail($q->id, $course_id, $employee_id);
                return $lesson_data ? $lesson_data->created_at : '-';
            })
            ->addColumn('lesson_end_date', function ($q) use ($course_id, $employee_id, $request) {
                $lesson_data = CustomHelper::getLessonDetail($q->id, $course_id, $employee_id);
                return $lesson_data ? $lesson_data->created_at : '-';
            })
            ->rawColumns(['actions', 'attendance', 'image', 'status', 'lesson_start_date', 'lesson_end_date'])
            ->make();
    }

    public function exportCourseAsCsv()
    {
        ini_set('max_execution_time', 300);
        return Excel::download(new CoursesExport, 'courses.csv', \Maatwebsite\Excel\Excel::CSV);
    }

    public function recordAttendance($slug)
    {
        $course = Course::where('slug', $slug)->first();
        $user_id = auth()->id();

        //dd($course);
        
        if ($course->is_online_course) {
            abort(403, 'Sorry! this course is not eligible for offline attendance');
        }

        $assigned = courseAssignment::whereRaw("FIND_IN_SET(?, assign_to)", [$user_id])->where([
            'course_id' => $course->id,
        ])->first();

        if(!$assigned) {
            //dd("yes not assingned");
            $latest_assignment = courseAssignment::where('course_id', $course->id)
                ->orderBy('id', 'desc')  // safer than latest()
                ->first();

            $assigned = courseAssignment::create([
                'course_id'           => $course->id,
                'assign_by'           => $user_id,
                'assign_to'           => $user_id,
                'assign_date'         => date('Y-m-d'),

                // If latest assignment exists → reuse its values, else defaults
                'due_date'            => optional($latest_assignment)->due_date,
                'is_pathway'          => optional($latest_assignment)->is_pathway ?? 0,
                'by_invitation'       => 1,
                'meeting_link'        => optional($latest_assignment)->meeting_link,
                'classroom_location'  => optional($latest_assignment)->classroom_location,
                'meeting_end_datetime'=> optional($latest_assignment)->meeting_end_datetime,
            ]);

            $assigned_to_user = CourseAssignmentToUser::create(
                [
                    'created_at' => date('Y-m-d H:i:s'),
                    'course_assignment_id' => $assigned->id,
                    'course_id' => $course->id,
                    'user_id' => $user_id,
                    'log_comment' => 'manually asigned to him/her',
                    'updated_at' => date('Y-m-d H:i:s'),
                    'by_pathway' => optional($latest_assignment)->is_pathway ?? 0,
                    'by_invitation' => 1
                ]
            );

            $has_assesment = 0;
            $has_feedback = CourseFeedback::query()
                                    ->where('course_id', $course->id)
                                    ->count() ?? 0;

            $agmt = Assignment::where('assignments.course_id', $course->id)
                                    ->join('courses', 'courses.id', '=', 'assignments.course_id')
                                    ->join('course_assignment', 'course_assignment.course_id', '=', 'courses.id')
                                    ->join('tests', 'tests.id', '=', 'assignments.test_id')
                                    ->join('test_questions', 'test_questions.test_id', '=', 'tests.id')
                                    //->whereRaw('FIND_IN_SET(?, `assign_to`) > 0', $logged_in_user_id)
                                    ->exists();
            if ($agmt) {
                $has_assesment = true;
            } 

            $sub_data = SubscribeCourse::updateOrCreate([
            'user_id' => $user_id,
            'course_id' => $course->id,
            ],
            [ 
                'has_assesment' => $has_assesment ?? 0,
                'has_feedback' => $has_feedback > 0 ? 1 : 0,
                'status' => 1,
                'assign_date' => date('Y-m-d'),
                'due_date' => $assigned->due_date,
                'is_attended' => 1,
                'by_invitation' => 1
            ]);
        }
        //dd($assigned, $user_id, $assigned_to_user);
        

        $name = auth()->user()->full_name;
        $message = "Dear <b>$name</b>,</br> Thank you for attending <b>$course->title</b> course with Delta academy. Your attendance has been recorded successfully.";

        $due_date = null;
        if ($assigned) {
            $due_date = $assigned->due_date;
            $message = "Dear <b>$name</b>,</br> Your attendance has already been recorded for the course <b>$course->title</b>.";
        }

        
        if (!$assigned) {

            courseAssignment::create([
                'course_id' => $course->id,
                'assign_to' => $user_id,
                'assign_date' => date('Y-m-d')
            ]);

        } 

        SubscribeCourse::updateOrCreate([
            'user_id' => $user_id,
            'course_id' => $course->id,
        ],
        [ 
            
            'status' => 1,
            'assign_date' => date('Y-m-d'),
            //'due_date' => $due_date,
            'is_attended' => 1,
            //'is_completed' => 1,
            //'completed_at' => date('Y-m-d H:i:s')
        ]);

        $progress_status = 'Not started';
        $progress = 0;

        $progress = CustomHelper::progress($course->id, $user_id);
        //dd($progress, "jj");
        
        if ($progress > 0 && $progress < 75) {
            $progress_status =  'In progress';
        } elseif ($progress >= 75) {
            $progress_status =  'Completed';
        }

        // make an entry
        SubscribeCourse::updateOrCreate([
            'user_id' => $user_id,
            'course_id' => $course->id,
        ],
        [   
            
            'assignment_progress' =>  $progress,
            'course_trainer_name' => CustomHelper::getCourseTrainerName($course->id) ?? null,
            'status' => 1,
            'assign_date' => date('Y-m-d'),
            //'due_date' => null,
        ]);

        $sub_detail = SubscribeCourse::where([
            'user_id' => $user_id,
            'course_id' => $course->id,
        ])->first();

        if($sub_detail) {
            if($sub_detail->has_assesment == 0 && $sub_detail->has_feedback == 0) {
                SubscribeCourse::updateOrCreate([
                    'user_id' => $user_id,
                    'course_id' => $course->id,
                ],
                [ 
                    
                    'status' => 1,
                    'assign_date' => date('Y-m-d'),
                    'is_attended' => 1,
                    'is_completed' => 1,
                    'grant_certificate' => 1,
                    'completed_at' => date('Y-m-d H:i:s')
                ]);
            }
        }

        return redirect("/course/$course->slug");
        // return view('frontend.offline-attendance-recorded', ['course_name' => $course->title, 'message' => $message]);
    }

    public function exportCourseAssignmentReportAsCsv()
    {
        ini_set('max_execution_time', 300);
        return Excel::download(new CourseAssignmentReportExport, 'course-assignment-report.csv');
    }

    private function buildRequestedLiveSessions(Course $course, Request $request): array
    {
        $scheduleType = $request->schedule_type;

        $startDateValue = $request->start_date ?? $course->getRawOriginal('start_date');
        $endDateValue = $request->expire_at ?? $course->getRawOriginal('expire_at');

        $startDate = \Carbon\Carbon::parse($startDateValue);
        $endDate = \Carbon\Carbon::parse($endDateValue);

        $sessions = [];

        if ($scheduleType === 'daily') {
            $time = $request->daily_time;
            $duration = (int)($request->daily_duration ?? 60);
            $repeat = $request->daily_repeat ?? 'every_day';

            $current = $startDate->copy();
            while ($current->lte($endDate)) {
                $isWeekday = $current->isWeekday();
                if ($repeat === 'every_day' || ($repeat === 'weekdays' && $isWeekday)) {
                    $sessions[] = [
                        'date' => $current->format('Y-m-d'),
                        'time' => $time,
                        'duration' => $duration,
                    ];
                }
                $current->addDay();
            }
        } elseif ($scheduleType === 'weekly') {
            $time = $request->weekly_time;
            $duration = (int)($request->weekly_duration ?? 60);
            $selectedDays = array_map('intval', $request->weekly_days ?? []);

            $current = $startDate->copy();
            while ($current->lte($endDate)) {
                if (in_array($current->dayOfWeek, $selectedDays)) {
                    $sessions[] = [
                        'date' => $current->format('Y-m-d'),
                        'time' => $time,
                        'duration' => $duration,
                    ];
                }
                $current->addDay();
            }
        } elseif ($scheduleType === 'custom') {
            $dates = $request->custom_dates ?? [];
            $times = $request->custom_times ?? [];
            $durations = $request->custom_durations ?? [];

            foreach ($dates as $i => $date) {
                if (!$date || !isset($times[$i])) continue;
                $sessionDate = \Carbon\Carbon::parse($date);
                if ($sessionDate->lt($startDate) || $sessionDate->gt($endDate)) continue;

                $sessions[] = [
                    'date' => $date,
                    'time' => $times[$i],
                    'duration' => (int)($durations[$i] ?? 60),
                ];
            }
        }

        return $sessions;
    }

    private function validateScheduleRequest(Request $request): void
    {
        if ($request->schedule_type === 'daily') {
            $request->validate([
                'daily_time' => 'required',
                'daily_duration' => 'required|integer|min:1',
                'daily_repeat' => 'required|in:every_day,weekdays',
            ]);
        } elseif ($request->schedule_type === 'weekly') {
            $request->validate([
                'weekly_days' => 'required|array|min:1',
                'weekly_days.*' => 'integer|between:0,6',
                'weekly_time' => 'required',
                'weekly_duration' => 'required|integer|min:1',
            ], [
                'weekly_days.required' => 'Please select at least one day for weekly sessions.',
            ]);
        } elseif ($request->schedule_type === 'custom') {
            $request->validate([
                'custom_dates' => 'required|array|min:1',
                'custom_dates.*' => 'required|date',
                'custom_times' => 'required|array|min:1',
                'custom_times.*' => 'required',
                'custom_durations' => 'required|array|min:1',
                'custom_durations.*' => 'required|integer|min:1',
            ], [
                'custom_dates.required' => 'Please add at least one session.',
            ]);
        }
    }

    private function validateMeetingProvider(Request $request): void
    {
        if ($request->course_type !== 'Offline') {
            return;
        }

        $request->validate([
            'session_meeting_link' => 'nullable|url',
            'meeting_provider' => [
                'nullable',
                function ($attribute, $value, $fail) {
                    if ($value && !LiveSession::normalizeMeetingProvider($value)) {
                        $fail('The selected meeting provider is invalid.');
                    }
                },
            ],
        ]);

        if ($request->schedule_type && !$request->filled('meeting_provider') && !$request->filled('session_meeting_link')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'meeting_provider' => ['Please select a meeting provider or enter a meeting link.'],
            ]);
        }
    }

    private function validateLiveCourseTrainerSchedule(Request $request, array $teacherIds, ?int $ignoreCourseId = null): void
    {
        if ($this->hasRecurringLiveSchedule($request)) {
            $this->validateScheduleRequest($request);
            $this->validateTrainerScheduleAvailability($request, $teacherIds, $ignoreCourseId);

            return;
        }

        if ($this->hasSingleMeetingSchedule($request)) {
            $this->validateSingleMeetingScheduleRequest($request);
            $this->validateSingleMeetingTrainerAvailability($request, $teacherIds, $ignoreCourseId);
        }
    }

    private function hasRecurringLiveSchedule(Request $request): bool
    {
        return in_array($request->schedule_type, ['daily', 'weekly', 'custom'], true);
    }

    private function hasSingleMeetingSchedule(Request $request): bool
    {
        return $request->filled('meeting_start_at')
            || $request->filled('meeting_start_date')
            || $request->filled('meeting_start_time')
            || $request->filled('meeting_duration');
    }

    private function validateSingleMeetingScheduleRequest(Request $request): void
    {
        if (!$request->filled('meeting_start_at') && $request->filled('meeting_start_date') && $request->filled('meeting_start_time')) {
            $request->merge([
                'meeting_start_at' => $request->meeting_start_date . ' ' . $request->meeting_start_time . ':00',
            ]);
        }

        $request->validate([
            'meeting_start_at' => 'required|date|after:now',
            'meeting_duration' => 'required|integer|min:1',
        ], [
            'meeting_start_at.after' => 'Meeting start date must be from the current date and time must be from the current time. Past time is not allowed.',
        ]);
    }

    private function validateSingleMeetingTrainerAvailability(Request $request, array $teacherIds, ?int $ignoreCourseId = null): void
    {
        $meetingStart = \Carbon\Carbon::parse($request->meeting_start_at);
        $meetingEnd = $meetingStart->copy()->addMinutes((int)$request->meeting_duration);

        $overlap = $this->findTrainerOverlappingSession($teacherIds, $meetingStart, $meetingEnd, $ignoreCourseId);

        if ($overlap) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'meeting_start_at' => [$this->formatTrainerOverlapMessage($overlap, $meetingStart, $meetingEnd)],
            ]);
        }
    }

    private function validateTrainerScheduleAvailability(Request $request, array $teacherIds, ?int $ignoreCourseId = null): void
    {
        $course = new Course();
        $course->start_date = $request->start_date;
        $course->expire_at = $request->expire_at;

        $requestedSessions = $this->buildRequestedLiveSessions($course, $request);

        if (empty($requestedSessions)) {
            $scheduleType = $request->schedule_type;
            $messages = [
                'weekly' => 'No live sessions were generated. The selected weekdays do not fall within the course date range (' . $request->start_date . ' to ' . $request->expire_at . '). Please check the course dates or change the selected days.',
                'daily' => 'No live sessions were generated. The course date range (' . $request->start_date . ' to ' . $request->expire_at . ') may not cover any valid session days. Please check the course dates.',
                'custom' => 'No live sessions were generated. No custom session dates were provided, or they fall outside the course range.',
            ];
            throw \Illuminate\Validation\ValidationException::withMessages([
                'schedule_type' => [$messages[$scheduleType] ?? 'No live sessions were generated. Please check the course start/end dates and selected schedule days.'],
            ]);
        }

        $this->validateRequestedLiveSessionsDoNotOverlap($requestedSessions);

        foreach ($requestedSessions as $session) {
            $sessionStart = \Carbon\Carbon::parse($session['date'] . ' ' . $session['time']);
            $sessionEnd = $sessionStart->copy()->addMinutes((int)$session['duration']);

            $overlap = $this->findTrainerOverlappingSession($teacherIds, $sessionStart, $sessionEnd, $ignoreCourseId);

            if ($overlap) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'schedule_type' => [$this->formatTrainerOverlapMessage($overlap, $sessionStart, $sessionEnd)],
                ]);
            }
        }
    }

    private function validateRequestedLiveSessionsDoNotOverlap(array $sessions): void
    {
        $normalizedSessions = [];

        foreach ($sessions as $session) {
            $start = \Carbon\Carbon::parse($session['date'] . ' ' . $session['time']);
            $normalizedSessions[] = [
                'start' => $start,
                'end' => $start->copy()->addMinutes((int)$session['duration']),
            ];
        }

        foreach ($normalizedSessions as $index => $session) {
            foreach (array_slice($normalizedSessions, $index + 1) as $otherSession) {
                if ($this->timeRangesOverlap($session['start'], $session['end'], $otherSession['start'], $otherSession['end'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'schedule_type' => [sprintf(
                            'Trainer is already assigned for another course at this time. Requested sessions overlap: %s to %s conflicts with %s to %s.',
                            $session['start']->format('Y-m-d H:i'),
                            $session['end']->format('H:i'),
                            $otherSession['start']->format('Y-m-d H:i'),
                            $otherSession['end']->format('H:i')
                        )],
                    ]);
                }
            }
        }
    }

    private function trainerHasOverlappingSession(array $teacherIds, \Carbon\Carbon $start, \Carbon\Carbon $end, ?int $ignoreCourseId = null): bool
    {
        return $this->findTrainerOverlappingSession($teacherIds, $start, $end, $ignoreCourseId) !== null;
    }

    private function findTrainerOverlappingSession(array $teacherIds, \Carbon\Carbon $start, \Carbon\Carbon $end, ?int $ignoreCourseId = null): ?array
    {
        $teacherIds = array_filter($teacherIds);

        if (empty($teacherIds)) {
            return null;
        }

        $singleMeetings = \DB::table('courses')
            ->join('course_user', 'courses.id', '=', 'course_user.course_id')
            ->whereIn('course_user.user_id', $teacherIds)
            ->whereNotNull('courses.meeting_start_at')
            ->whereNotNull('courses.meeting_duration');

        if ($ignoreCourseId) {
            $singleMeetings->where('courses.id', '!=', $ignoreCourseId);
        }

        foreach ($singleMeetings->select('courses.id as course_id', 'courses.title as course_title', 'courses.meeting_start_at', 'courses.meeting_duration')->get() as $meeting) {
            $meetingStart = \Carbon\Carbon::parse($meeting->meeting_start_at);
            $meetingEnd = $meetingStart->copy()->addMinutes((int)$meeting->meeting_duration);

            if ($this->timeRangesOverlap($start, $end, $meetingStart, $meetingEnd)) {
                return [
                    'course_id' => $meeting->course_id,
                    'course_title' => $meeting->course_title,
                    'session_start' => $meetingStart,
                    'session_end' => $meetingEnd,
                    'duration' => (int)$meeting->meeting_duration,
                    'source' => 'course_meeting',
                ];
            }
        }

        $liveSessions = \DB::table('live_sessions')
            ->join('course_user', 'live_sessions.course_id', '=', 'course_user.course_id')
            ->join('courses', 'courses.id', '=', 'live_sessions.course_id')
            ->whereIn('course_user.user_id', $teacherIds);

        if ($ignoreCourseId) {
            $liveSessions->where('live_sessions.course_id', '!=', $ignoreCourseId);
        }

        foreach ($liveSessions->select('live_sessions.course_id', 'courses.title as course_title', 'live_sessions.id as live_session_id', 'live_sessions.session_date', 'live_sessions.session_time', 'live_sessions.duration')->get() as $session) {
            $sessionDate = \Carbon\Carbon::parse($session->session_date)->format('Y-m-d');
            $sessionStart = \Carbon\Carbon::parse($sessionDate . ' ' . $session->session_time);
            $sessionEnd = $sessionStart->copy()->addMinutes((int)$session->duration);

            if ($this->timeRangesOverlap($start, $end, $sessionStart, $sessionEnd)) {
                return [
                    'course_id' => $session->course_id,
                    'course_title' => $session->course_title,
                    'live_session_id' => $session->live_session_id,
                    'session_start' => $sessionStart,
                    'session_end' => $sessionEnd,
                    'duration' => (int)$session->duration,
                    'source' => 'live_session',
                ];
            }
        }

        return null;
    }

    private function timeRangesOverlap(\Carbon\Carbon $startA, \Carbon\Carbon $endA, \Carbon\Carbon $startB, \Carbon\Carbon $endB): bool
    {
        return $startA->lt($endB) && $endA->gt($startB);
    }

    private function formatTrainerOverlapMessage(array $overlap, \Carbon\Carbon $requestedStart, \Carbon\Carbon $requestedEnd): string
    {
        $courseTitle = $overlap['course_title'] ?? 'another course';
        $existingStart = $overlap['session_start'];
        $existingEnd = $overlap['session_end'];

        return sprintf(
            'Trainer is already assigned for another course at this time. Conflict with "%s" on %s from %s to %s. Requested session: %s to %s.',
            $courseTitle,
            $existingStart->format('Y-m-d'),
            $existingStart->format('H:i'),
            $existingEnd->format('H:i'),
            $requestedStart->format('Y-m-d H:i'),
            $requestedEnd->format('H:i')
        );
    }

    private function generateLiveSessions(Course $course, Request $request): int
    {
        $provider = LiveSession::normalizeMeetingProvider($request->meeting_provider);
        $providerSlug = $request->meeting_provider;
        $manualMeetingLink = $request->filled('session_meeting_link') ? $request->session_meeting_link : null;
        $timezone = $request->meeting_timezone ?? 'Asia/Riyadh';
        $scheduleType = $request->schedule_type;
        $sessions = $this->buildRequestedLiveSessions($course, $request);

        if (empty($sessions)) {
            $messages = [
                'weekly' => 'No live sessions were generated. The selected weekdays do not fall within the course date range (' . $course->start_date . ' to ' . $course->expire_at . '). Please check the course dates or change the selected days.',
                'daily' => 'No live sessions were generated. The course date range (' . $course->start_date . ' to ' . $course->expire_at . ') may not cover any valid session days. Please check the course dates.',
                'custom' => 'No live sessions were generated. No custom session dates were provided, or they fall outside the course range.',
            ];
            throw \Illuminate\Validation\ValidationException::withMessages([
                'schedule_type' => [$messages[$scheduleType] ?? 'No live sessions were generated. Please check the course start/end dates and selected schedule days.'],
            ]);
        }

        // Delete existing sessions only after confirming new sessions exist
        $course->liveSessions()->delete();

        $lastSessionDate = null;
        $failedCount = 0;

        foreach ($sessions as $session) {
            $sessionDateTime = $session['date'] . ' ' . $session['time'] . ':00';

            // Create meeting via provider for each session
            $meetingLink = null;
            $meetingId = null;
            $hostUrl = null;

            $meetingRequest = new Request();
            $meetingRequest->merge([
                'meeting_start_at' => $sessionDateTime,
                'meeting_duration' => $session['duration'],
                'meeting_timezone' => $timezone,
            ]);

            if ($manualMeetingLink) {
                $meetingLink = $manualMeetingLink;
            } else {
                try {
                    $meetingData = $this->createMeetingViaModule($provider, $meetingRequest, $course);
                    if ($meetingData) {
                        $meetingLink = $meetingData['meeting_join_url'] ?? null;
                        $meetingId = $meetingData['meeting_id'] ?? null;
                        $hostUrl = $meetingData['meeting_host_url'] ?? null;
                    }
                    if (!$meetingLink) {
                        $failedCount++;
                    }
                } catch (\Throwable $e) {
                    \Log::warning("Failed to create meeting for session {$session['date']}: " . $e->getMessage());
                    $failedCount++;
                }
            }

            LiveSession::create([
                'course_id' => $course->id,
                'provider' => $providerSlug,
                'meeting_provider' => $provider,
                'session_date' => $session['date'],
                'session_time' => $session['time'],
                'meeting_link' => $meetingLink,
                'meeting_id' => $meetingId,
                'host_url' => $hostUrl,
                'duration' => $session['duration'],
                'recurrence_type' => $scheduleType,
                'created_by' => \Auth::id(),
            ]);

            $lastSessionDate = $session['date'];
        }

        // Update course with last session date
        if ($lastSessionDate) {
            $course->last_session_date = $lastSessionDate;
            $course->save();
        }

        return $failedCount;
    }

    /**
     * Regenerate meeting links for sessions that have null meeting_link.
     */
    public function regenerateMeetingLinks(Request $request, $courseId)
    {
        if (!Gate::allows('course_edit')) {
            return abort(401);
        }

        $request->validate([
            'session_meeting_link' => 'nullable|url',
        ]);

        $course = Course::findOrFail($courseId);
        $sessions = $course->liveSessions()->whereNull('meeting_link')->get();

        if ($sessions->isEmpty()) {
            return back()->withFlashSuccess('All sessions already have meeting links.');
        }

        $timezone = $course->meeting_timezone ?? 'Asia/Riyadh';
        $manualMeetingLink = $request->filled('session_meeting_link') ? $request->session_meeting_link : null;
        $successCount = 0;
        $failedCount = 0;

        foreach ($sessions as $session) {
            $provider = $session->meeting_provider ?: LiveSession::normalizeMeetingProvider($course->meeting_provider);

            if ($manualMeetingLink) {
                $session->update([
                    'meeting_link' => $manualMeetingLink,
                    'meeting_provider' => $provider,
                ]);
                $successCount++;
                continue;
            }

            if (!$provider || !$this->canCreateMeetingsForProvider($provider)) {
                return back()->withFlashDanger('Enter a manual meeting link before regenerating, or configure an active meeting provider integration.');
            }

            $timeFormatted = \Carbon\Carbon::parse($session->session_time)->format('H:i:s');
            $sessionDateTime = $session->session_date->format('Y-m-d') . ' ' . $timeFormatted;

            $meetingRequest = new Request();
            $meetingRequest->merge([
                'meeting_start_at' => $sessionDateTime,
                'meeting_duration' => $session->duration,
                'meeting_timezone' => $timezone,
            ]);

            try {
                if (!$provider) {
                    $failedCount++;
                    continue;
                }

                $meetingData = $this->createMeetingViaModule($provider, $meetingRequest, $course);
                if ($meetingData && $meetingData['meeting_join_url']) {
                    $session->update([
                        'meeting_link' => $meetingData['meeting_join_url'],
                        'meeting_id' => $meetingData['meeting_id'] ?? null,
                        'host_url' => $meetingData['meeting_host_url'] ?? null,
                        'meeting_provider' => $provider,
                    ]);
                    $successCount++;
                } else {
                    $failedCount++;
                }
            } catch (\Throwable $e) {
                \Log::warning("Failed to regenerate meeting for session {$session->id}: " . $e->getMessage());
                $failedCount++;
            }
        }

        if ($successCount === 0 && $failedCount > 0) {
            return back()->withFlashDanger("Failed to regenerate any meeting links ({$failedCount} failed). Please check your {$provider} credentials in External Apps settings.");
        }

        if ($failedCount > 0) {
            return back()->withFlashDanger("Regenerated {$successCount} meeting link(s), but {$failedCount} failed. Please check your meeting provider credentials in External Apps settings.");
        }

        return back()->withFlashSuccess("Successfully regenerated {$successCount} meeting link(s).");
    }

    private function createMeetingViaModule(?string $provider, Request $request, Course $course): ?array
    {
        $provider = LiveSession::normalizeMeetingProvider($provider);

        if (!$provider) {
            return null;
        }

        if ($provider === 'zoom') {
            if (class_exists(\Modules\Zoom\Services\ZoomMeetingService::class)) {
                $service = new \Modules\Zoom\Services\ZoomMeetingService();
                $meeting = $service->createMeeting(
                    $course->title,
                    $request->meeting_start_at,
                    $request->meeting_duration,
                    $request->meeting_timezone
                );

                if ($meeting) {
                    return [
                        'meeting_id'       => $meeting['id'],
                        'meeting_join_url' => $meeting['join_url'],
                        'meeting_host_url' => $meeting['host_url'] ?? null,
                    ];
                }
            }

            if (class_exists(\App\Services\ZoomService::class)) {
                $service = app(\App\Services\ZoomService::class);
                $user = $service->getFirstUser();

                if (!$user) {
                    return null;
                }

                $response = $service->createMeeting($user['id'], [
                    'topic' => $course->title,
                    'type' => 2,
                    'start_time' => $request->meeting_start_at,
                    'duration' => $request->meeting_duration,
                    'timezone' => $request->meeting_timezone,
                    'settings' => [
                        'join_before_host' => (bool) config('zoom.join_before_host'),
                        'host_video' => (bool) config('zoom.host_video'),
                        'participant_video' => (bool) config('zoom.participant_video'),
                        'mute_upon_entry' => (bool) config('zoom.mute_upon_entry'),
                        'waiting_room' => (bool) config('zoom.waiting_room'),
                        'approval_type' => config('zoom.approval_type'),
                        'audio' => config('zoom.audio'),
                        'auto_recording' => config('zoom.auto_recording'),
                    ],
                ]);

                if ($response->successful()) {
                    $meeting = $response->json();

                    return [
                        'meeting_id'       => $meeting['id'],
                        'meeting_join_url' => $meeting['join_url'],
                        'meeting_host_url' => $meeting['start_url'] ?? null,
                    ];
                }
            }
        } elseif ($provider === 'teams') {
            if (!class_exists(\Modules\Teams\Services\TeamsMeetingService::class)) {
                return null;
            }

            $service = new \Modules\Teams\Services\TeamsMeetingService();
            $meeting = $service->createMeeting(
                $course->title,
                $request->meeting_start_at,
                $request->meeting_duration,
                $request->meeting_timezone
            );

            if ($meeting) {
                return [
                    'meeting_id'       => $meeting['id'],
                    'meeting_join_url' => $meeting['join_url'],
                    'meeting_host_url' => $meeting['host_url'] ?? null,
                ];
            }
        } elseif ($provider === 'google_meet') {
            if (!class_exists(\Modules\GoogleMeetIntegration\Services\GoogleMeetService::class)) {
                return null;
            }

            $service = new \Modules\GoogleMeetIntegration\Services\GoogleMeetService();
            
            $hostEmail = null;
            $teacherEmails = $course->teachers->pluck('email')->toArray();
            if (!empty($teacherEmails)) {
                $hostEmail = $teacherEmails[0];
            }

            $studentEmails = $course->students->pluck('email')->toArray();
            $attendees = array_merge($teacherEmails, $studentEmails);

            $meeting = $service->createMeeting(
                $course->title,
                $request->meeting_start_at,
                $request->meeting_duration,
                $request->meeting_timezone,
                $hostEmail,
                $attendees
            );

            if ($meeting) {
                return [
                    'meeting_id'       => $meeting['id'],
                    'meeting_join_url' => $meeting['join_url'],
                    'meeting_host_url' => $meeting['host_url'] ?? null,
                ];
            }
        }
        return null;
    }

    private function meetingProviderOptions(): array
    {
        return [
            'zoom' => 'Zoom',
            'teams' => 'Microsoft Teams',
            'google-meet-integration' => 'Google Meet',
        ];
    }

    private function canCreateMeetingsForProvider(?string $provider): bool
    {
        return match (LiveSession::normalizeMeetingProvider($provider)) {
            'zoom' => class_exists(\Modules\Zoom\Services\ZoomMeetingService::class) || class_exists(\App\Services\ZoomService::class),
            'teams' => class_exists(\Modules\Teams\Services\TeamsMeetingService::class),
            'google_meet' => class_exists(\Modules\GoogleMeetIntegration\Services\GoogleMeetService::class),
            default => false,
        };
    }

    private function sendMeetingInviteToStudents(Course $course, array $studentIds): void
    {
        $students = User::whereIn('id', $studentIds)->get();

        // Google Meet integration: Add as attendee if course has a meeting
        if ($course->meeting_provider == 'google-meet-integration' && $course->meeting_id) {
            $service = new \Modules\GoogleMeetIntegration\Services\GoogleMeetService();
            $hostEmail = $course->teachers->first()->email ?? null;
            foreach ($students as $student) {
                $service->addAttendeeToMeeting($course->meeting_id, $student->email, $hostEmail);
            }
        }

        foreach ($students as $student) {
            \Illuminate\Support\Facades\Mail::to($student->email)
                ->send(new \App\Mail\CourseMeetingInvite($course));
        }
    }

}