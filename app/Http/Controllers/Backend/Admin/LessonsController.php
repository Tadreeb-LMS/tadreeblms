<?php

namespace App\Http\Controllers\Backend\Admin;

use App\Helpers\CustomHelper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\FileUploadTrait;
use App\Http\Requests\Admin\StoreLessonsRequest;
use App\Http\Requests\Admin\UpdateLessonsRequest;
use App\Models\Course;
use App\Models\CourseTimeline;
use App\Models\Lesson;
use App\Models\LessonVideo;
use App\Models\Media;
use App\Models\Test;
use App\Notifications\Backend\LessonNotification;
use App\Services\NotificationSettingsService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class LessonsController extends Controller
{
    use FileUploadTrait;
    private const LESSON_VIDEO_CHUNK_SIZE = 1048576; // 1 MB

    public function index(Request $request)
    {
        if (!Gate::allows('lesson_access')) {
            return abort(401);
        }

        $courses = Course::orderBy('title')->get(['id', 'title']);

        return view('backend.lessons.index', compact('courses'));
    }

    public function getData(Request $request)
    {

        $has_view   = auth()->user()->can('lesson_view');
        $has_edit   = auth()->user()->can('lesson_edit');
        $has_delete = auth()->user()->can('lesson_delete');

        $lessons = Lesson::query()
            ->select('lessons.*')
            ->with(['attendance_list', 'course'])
            ->orderBy('created_at', 'desc')
            ->where(function ($query) {
                $query->where('live_lesson', 0)->orWhereNull('live_lesson');
            });

        if ($request->show_deleted == 1) {
            if (!Gate::allows('lesson_delete')) {
                return abort(401);
            }
            $lessons->onlyTrashed();
        }

        if ($request->filled('status') && in_array($request->status, ['published', 'unpublished'])) {
            $lessons->where('published', $request->status === 'published' ? 1 : 0);
        }

        if ($request->filled('course_id') && is_numeric($request->course_id)) {
            $lessons->where('course_id', (int) $request->course_id);
        }

        $lessons->orderBy('lessons.id', 'asc');

        return DataTables::of($lessons)
            ->addIndexColumn()
            ->addColumn('actions', function ($q) use ($has_view, $has_edit, $has_delete, $request) {
                if ($request->show_deleted == 1) {
                    return view('backend.datatable.action-trashed')->with([
                        'route_label' => 'admin.lessons',
                        'label'       => 'id',
                        'value'       => $q->id,
                    ]);
                }

                $actions = '<div class="action-pill">';

                if ($has_view) {
                    $actions .= '<a href="' . route('admin.lessons.show', ['lesson' => $q->id]) . '">'
                        . '<i class="fa fa-eye" aria-hidden="true"></i></a>';
                }

                if ($has_edit) {
                    $actions .= '<a href="' . route('admin.lessons.edit', ['lesson' => $q->id]) . '">'
                        . '<i class="fa fa-edit" aria-hidden="true"></i></a>';
                }

                $actions .= '</div>';

                return $actions;
            })
            ->editColumn('course', function ($q) {
                if ($q->course) {
                    return '<a href="' . route('admin.courses.edit', $q->course->id) . '" class="text-primary">'
                        . e($q->course->title) .
                    '</a>';
                }

                return 'N/A';
            })
            ->addColumn('attendance', function ($q) {
                $courseId = (int) ($q->course_id ?? optional($q->course)->id ?? 0);

                if ($courseId <= 0 || !$q->attendance_list || $q->attendance_list->isEmpty()) {
                    return 0;
                }

                return '<a href="' . route('attendance.attendance.list', [$courseId, $q->id]) . '">'
                    . 'View All (' . $q->attendance_list->count() . ')</a>';
            })
            ->addColumn('qr_code', function ($q) {
                $courseId = (int) ($q->course_id ?? optional($q->course)->id ?? 0);

                if ($courseId <= 0) {
                    return 'N/A';
                }

                $modalId    = 'qrModal_' . $q->id;
                $qrCodeHtml = \QrCode::size(200)->generate(
                    route('attendance.attendance.lesson', [$courseId, $q->id])
                );

                return '
                    <a href="javascript:void(0);" data-toggle="modal" data-target="#' . $modalId . '">
                        <i class="fa fa-qrcode ml-3" style="color:#ccc;"></i>
                    </a>
                    <div class="modal fade" id="' . $modalId . '" tabindex="-1" role="dialog"
                         aria-labelledby="qrModalLabel_' . $q->id . '" aria-hidden="true">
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
                                    <p class="mt-2 small text-muted">Scan to open attendance link</p>
                                </div>
                            </div>
                        </div>
                    </div>';
            })
            ->editColumn('lesson_image', function ($q) {
                return $q->lesson_image
                    ? '<img height="50px" src="' . asset('storage/uploads/' . $q->lesson_image) . '">'
                    : 'N/A';
            })
            ->editColumn('free_lesson', fn($q) => $q->free_lesson == 1 ? 'Yes' : 'No')
            ->editColumn('published', fn($q) => $q->published == 1 ? 'Yes' : 'No')
            ->rawColumns(['lesson_image', 'course', 'qr_code', 'attendance', 'actions'])
            ->make();
    }

    public function selectCourse()
    {
        if (!Gate::allows('lesson_create')) {
            return abort(401);
        }

        $courses = Course::has('category')->orderBy('title')->get();

        return view('backend.lessons.select-course', compact('courses'));
    }

    public function create(Request $request)
    {
        if (!Gate::allows('lesson_create')) {
            return abort(401);
        }

        $courses     = Course::has('category')->get()->pluck('title', 'id')->prepend('Please select', '');
        $courses_all = null;
        $temp_id     = bin2hex(random_bytes(8));

        return view('backend.lessons.create', compact('courses', 'courses_all', 'temp_id'));
    }

    public function checkCourse(Request $request)
    {
        $course = Course::with('category')->find((int) $request->id);

        return response()->json([
            'success'  => true,
            'category' => $course->category->name ?? null,
            'start_date'  => $course->start_date,
            'expire_at'    => $course->expire_at,
        ]);
    }
    
    public function uploadVideoChunk(Request $request)
    {
        if (!Gate::allows('lesson_create')) {
            return abort(401);
        }

        $data = $request->validate([
            'upload_id' => 'required|uuid',
            'chunk_index' => 'required|integer|min:0',
            'total_chunks' => 'required|integer|min:1',
            'total_size' => 'required|integer|min:1',
            'file_name' => 'required|string|max:255',
            'file' => 'required|file|max:2048',
        ]);

        $allowedExtensions = [
            'mp4',
            'mov',
            'avi',
            'webm',
            'm4v',
            'mkv',
        ];

        $extension = strtolower(
            pathinfo($data['file_name'], PATHINFO_EXTENSION)
        );

        if (!in_array($extension, $allowedExtensions, true)) {
            return response()->json([
                'status' => 'error',
                'clientmsg' => 'Unsupported video format.',
            ], 422);
        }

        $expectedChunks = (int) ceil(
            $data['total_size'] / self::LESSON_VIDEO_CHUNK_SIZE
        );

        if ((int) $data['total_chunks'] !== $expectedChunks) {
            return response()->json([
                'status' => 'error',
                'clientmsg' => 'Invalid video chunk information.',
            ], 422);
        }

        if ((int) $data['chunk_index'] >= (int) $data['total_chunks']) {
            return response()->json([
                'status' => 'error',
                'clientmsg' => 'Invalid video chunk index.',
            ], 422);
        }

        $userId = auth()->id();

        $chunkDirectory =
            'lesson_video_chunks/' .
            $userId .
            '/' .
            $data['upload_id'];

        $assembledPath =
            'lesson_video_uploads/' .
            $userId .
            '/' .
            $data['upload_id'] .
            '.' .
            $extension;

        $localDisk = Storage::disk('local');

        /*
         * If the final file already exists, this is most likely a retry
         * of the last chunk after a lost response.
         */
        if ($localDisk->exists($assembledPath)) {
            return response()->json([
                'status' => 'success',
                'completed' => true,
                'uploaded_file_path' => $assembledPath,
            ]);
        }

        $localDisk->makeDirectory($chunkDirectory);

        /*
         * Store each chunk independently.
         */
        $request->file('file')->storeAs(
            $chunkDirectory,
            $data['chunk_index'] . '.part',
            'local'
        );

        /*
         * Do not assemble until every chunk has arrived.
         */
        if ((int) $data['chunk_index'] < ((int) $data['total_chunks'] - 1)) {
            return response()->json([
                'status' => 'success',
                'completed' => false,
                'chunk_index' => (int) $data['chunk_index'],
            ]);
        }

        /*
         * Verify that all chunks exist before assembling.
         */
        for ($index = 0; $index < (int) $data['total_chunks']; $index++) {
            $chunkPath = $chunkDirectory . '/' . $index . '.part';

            if (!$localDisk->exists($chunkPath)) {
                return response()->json([
                    'status' => 'error',
                    'clientmsg' => 'Some video chunks are missing. Please retry the upload.',
                ], 409);
            }
        }

        $localDisk->makeDirectory(
            dirname($assembledPath)
        );

        $destinationPath = $localDisk->path($assembledPath);

        $destination = fopen($destinationPath, 'wb');

        if ($destination === false) {
            return response()->json([
                'status' => 'error',
                'clientmsg' => 'Unable to create the uploaded video.',
            ], 500);
        }

        try {
            for ($index = 0; $index < (int) $data['total_chunks']; $index++) {
                $chunkPath = $chunkDirectory . '/' . $index . '.part';
                $chunkAbsolutePath = $localDisk->path($chunkPath);

                $source = fopen($chunkAbsolutePath, 'rb');

                if ($source === false) {
                    throw new Exception(
                        'Unable to read video chunk ' . $index
                    );
                }

                stream_copy_to_stream($source, $destination);

                fclose($source);
            }

            fclose($destination);

            $actualSize = $localDisk->size($assembledPath);

            if ((int) $actualSize !== (int) $data['total_size']) {
                $localDisk->delete($assembledPath);

                throw new Exception(
                    'Uploaded video size does not match the original file size.'
                );
            }

            /*
             * Chunks are no longer required after successful assembly.
             */
            $localDisk->deleteDirectory($chunkDirectory);

            return response()->json([
                'status' => 'success',
                'completed' => true,
                'uploaded_file_path' => $assembledPath,
            ]);
        } catch (Exception $e) {
            if (is_resource($destination)) {
                fclose($destination);
            }

            Log::error('Lesson video chunk assembly failed: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'clientmsg' => 'Video upload failed. Please try again.',
            ], 500);
        }
    }

    private function finalizeChunkedVideo(string $uploadedPath): string
    {
        $userPrefix = 'lesson_video_uploads/' . auth()->id() . '/';

        if (!Str::startsWith($uploadedPath, $userPrefix)) {
            throw new Exception('Invalid uploaded video path.');
        }

        $localDisk = Storage::disk('local');

        if (!$localDisk->exists($uploadedPath)) {
            throw new Exception('Uploaded video was not found.');
        }

        $extension = strtolower(
            pathinfo($uploadedPath, PATHINFO_EXTENSION)
        );

        $allowedExtensions = [
            'mp4',
            'mov',
            'avi',
            'webm',
            'm4v',
            'mkv',
        ];

        if (!in_array($extension, $allowedExtensions, true)) {
            throw new Exception('Unsupported video format.');
        }

        $finalPath =
            'lesson_videos/' .
            Str::uuid() .
            '.' .
            $extension;

        $stream = $localDisk->readStream($uploadedPath);

        if ($stream === false) {
            throw new Exception('Unable to read uploaded video.');
        }

        $stored = Storage::disk('public')->writeStream(
            $finalPath,
            $stream
        );

        if (is_resource($stream)) {
            fclose($stream);
        }

        if ($stored === false) {
            throw new Exception('Unable to store uploaded video.');
        }

        $localDisk->delete($uploadedPath);

        return $finalPath;
    }

    public function store(StoreLessonsRequest $request)
    {
        if (!Gate::allows('lesson_create')) {
            return abort(401);
        }

        $titles = $request->input('title', []);

        $count = is_array($titles) ? count($titles) : 0;

        $hasAttachment = false;

        foreach ($request->allFiles() as $key => $files) {

            if (
                str_starts_with($key, 'downloadable_files_') ||
                str_starts_with($key, 'add_pdf_') ||
                str_starts_with($key, 'add_audio_')
            ) {

                if (!empty($files)) {
                    $hasAttachment = true;
                    break;
                }
            }
        }

        if (!$hasAttachment && !empty($request->videos)) {

            foreach ($request->videos as $video) {

                if (
                    !empty($video['url']) ||
                    isset($video['file']) ||
                    !empty($video['title'])
                ) {
                    $hasAttachment = true;
                    break;
                }
            }
        }

        if (!$hasAttachment) {

            return response()->json([
                'status' => 'error',
                'clientmsg' => 'Please add at least one content attachment to proceed.'
            ], 422);
        }

        if ($count < 1) {
            return response()->json([
                'status' => 'error',
                'clientmsg' => 'No lesson title received. Please fill at least one lesson title and try again.'
            ], 422);
        }

        $chunkedVideoPaths = [];

        DB::beginTransaction();

        try {
            for ($i = 0; $i < $count; $i++) {
                $slug = bin2hex(random_bytes(8)) . Str::slug($request->title[$i]);

                if (Lesson::where('slug', $slug)->exists()) {
                    throw new Exception('Slug already exists.');
                }


                $lesson_data = $request->except('downloadable_files', 'lesson_image', 'slug', 'title', 'arabic_title', 'short_text', 'full_text', 'duration', 'lesson_start_date', 'videos', 'published')
                + ['position' => Lesson::where('course_id', $request->course_id)->max('position') + 1];

                // Checkbox fields can be omitted by some clients; enforce a DB-safe value.
                $lesson_data['published'] = (int) $request->boolean('published');

                //dd($lesson_data);
                
                $lesson = Lesson::create($lesson_data);
               
                $temp_id = $request->temp_id ?? null;
                $lesson->temp_id = $temp_id;
                $lesson->published = is_array($request->published) ? ($request->published[$i] ?? 0) : ($request->published ?? 0);
                $lesson->slug = $slug;
                $lesson->title = $request->title[$i];
                $lesson->arabic_title = $request->arabic_title[$i] ?? null;
                $lesson->duration = $request->duration[$i] ?? null;
                $lesson->short_text = $request->short_text[$i] ?? null;
                $lesson->full_text = $request->full_text[$i] ?? null;
                $rawLessonStartDate = $request->lesson_start_date[$i] ?? null;
                $lesson->lesson_start_date = !empty($rawLessonStartDate) ? date('Y-m-d H:i', strtotime($rawLessonStartDate)) : null;
                $lesson->save();

                // Save videos for this specific lesson.
                // The create form uses a global videoIndex (0, 1, 2...) across all videos.
                // For a single lesson all submitted videos belong to this lesson, so collect
                // every valid entry from videos[]. For bulk lesson creation keep the existing
                // lesson-index based mapping.
                $singleVideoKeys = ['title', 'type', 'url', 'is_preview', 'file'];
                $lessonVideos = [];

                if ($count == 1) {
                    foreach ($request->input('videos', []) as $vIdx => $vData) {
                        if (is_array($vData) && count(array_intersect($singleVideoKeys, array_keys($vData))) > 0) {
                            $lessonVideos[$vIdx] = $vData;
                        }
                    }
                } else {
                    $lessonVideosRaw = $request->input("videos.$i", []);
                    if (empty($lessonVideosRaw)) {
                        $lessonVideosRaw = $request->input('videos.' . ($i + 1), []);
                    }
                    if (is_array($lessonVideosRaw) && !empty($lessonVideosRaw)) {
                        $looksLikeSingleVideo = count(array_intersect($singleVideoKeys, array_keys($lessonVideosRaw))) > 0;
                        if ($looksLikeSingleVideo) {
                            $lessonVideos[$i] = $lessonVideosRaw;
                        } else {
                            $lessonVideos = $lessonVideosRaw;
                        }
                    }
                }

                if (count($lessonVideos) > 0) {
                    $sortOrder = 0;
                    foreach ($lessonVideos as $vIdx => $video) {
                        if (!is_array($video)) {
                            continue;
                        }

                        $filePath = null;
                        if (!empty($video['uploaded_file_path'])) {
                            $filePath = $this->finalizeChunkedVideo(
                                $video['uploaded_file_path']
                            );
                            $chunkedVideoPaths[] = $filePath;
                        } elseif ($request->hasFile("videos.$vIdx.file")) {
                            $filePath = $request->file("videos.$vIdx.file")
                                ->store('lesson_videos', 'public');
                        }

                        LessonVideo::create([
                            'lesson_id' => $lesson->id,
                            'title' => $video['title'] ?? null,
                            'type' => $video['type'] ?? 'upload',
                            'url' => $video['url'] ?? null,
                            'file_path' => $filePath,
                            'sort_order' => $sortOrder,
                            'is_preview' => isset($video['is_preview']) ? 1 : 0
                        ]);

                        $sortOrder++;
                    }
                }
                // Lesson added notification

                try {
                    $notificationSettings = app(NotificationSettingsService::class);
                    if ($notificationSettings->shouldNotify('lessons', 'lesson_added', 'email')) {
                        $lessonCourse = Course::find($request->course_id);
                        LessonNotification::sendLessonAddedEmail(\Auth::user(), $lesson, $lessonCourse);
                        LessonNotification::createLessonAddedBell(\Auth::user(), $lesson, $lessonCourse);
                    }
                } catch (\Exception $e) {
                    Log::error('Failed to send lesson added notification: ' . $e->getMessage());
                }

                $filesPointer    = $i + 1;
                $mediaTypes      = $request->input('media_type_' . $filesPointer, []);
                $videoFiles      = $request->file('video_file_' . $filesPointer, []);
                $downloadedFiles = $request->file('downloadable_files_' . $filesPointer, []);
                $addPdfs         = $request->file('add_pdf_' . $filesPointer, []);
                $audioFiles      = $request->file('add_audio_' . $filesPointer, []);

                if (!empty($downloadedFiles)) {
                    $this->saveAllFilesByLesson($downloadedFiles, 'downloadable_files', Lesson::class, $lesson, $filesPointer, 'download_file');
                }


                if (!empty($addPdfs)) {
                    $this->saveAllFilesByLesson($addPdfs, 'add_pdf', Lesson::class, $lesson, $filesPointer, 'lesson_pdf');
                }

                if (!empty($audioFiles)) {
                    $this->saveAllFilesByLesson($audioFiles, 'add_audio', Lesson::class, $lesson, $filesPointer, 'lesson_audio');
                }

                if (!empty($mediaTypes)) {
                    foreach ($mediaTypes as $mediaType) {
                        if (in_array($mediaType, ['youtube', 'vimeo', 'embed'])) {
                            $videoUrl = trim((string) $request->video);
                            $name     = $lesson->title . ' - video';
                            Media::create([
                                'model_type' => Lesson::class,
                                'model_id'   => $lesson->id,
                                'name'       => $name,
                                'url'        => $videoUrl,
                                'type'       => $mediaType,
                                'file_name'  => $name,
                                'size'       => 0,
                            ]);
                        }

                        if ($mediaType === 'upload') {
                            $this->saveAllFilesByLesson($videoFiles, 'video_file', Lesson::class, $lesson, $filesPointer, $mediaType);
                        }
                    }
                }

                $sequence = 1;
                if ($lesson->course->courseTimeline->count() > 0) {
                    $sequence = $lesson->course->courseTimeline->max('sequence') + 1;
                }

                if ($lesson->published == 1) {
                    $timeline = CourseTimeline::where('model_type', Lesson::class)
                        ->where('model_id', $lesson->id)
                        ->where('course_id', $request->course_id)
                        ->first();

                    if (!$timeline) {
                        $timeline             = new CourseTimeline();
                        $timeline->course_id  = $request->course_id;
                        $timeline->model_id   = $lesson->id;
                        $timeline->model_type = Lesson::class;
                        $timeline->sequence   = $sequence;
                        $timeline->save();
                    }
                }
            }

            Course::where('id', $request->course_id)->update(['current_step' => 'lesson-added']);

  

            DB::commit();

            CustomHelper::updateToAllUserAssignedToCourse($request->course_id);

            return response()->json([
                'status'     => 'success',
                'temp_id'    => $request->temp_id,
                'media_type' => $request->media_type,
                'clientmsg'  => 'Added successfully',
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            foreach ($chunkedVideoPaths as $chunkedVideoPath) {
                Storage::disk('public')->delete($chunkedVideoPath);
            }
            Log::error('Lesson save failed: ' . $e->getMessage());

            return response()->json(['status' => 'error', 'clientmsg' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    public function edit($id)
    {
        if (!Gate::allows('lesson_edit')) {
            return abort(401);
        }


        $courses    = Course::has('category')->get()->pluck('title', 'id')->prepend('Please select', '');
        $lesson     = Lesson::with(['media', 'mediaVideo', 'videos'])->findOrFail($id);
        $videos     = $lesson->media ? $lesson->media()->pluck('url')->implode(',') : '';
        $mediavideo = $lesson->mediaVideo;

        

        return view('backend.lessons.edit', compact('mediavideo', 'lesson', 'courses', 'videos'));
    }

    private function syncLessonVideos(Request $request, Lesson $lesson): void
    {
        $submittedVideos = $request->input('videos', []);

        if (!is_array($submittedVideos)) {
            return;
        }

        $sortOrder = 0;
        $allowedTypes = ['upload', 'youtube', 'vimeo', 'embed'];

        foreach ($submittedVideos as $index => $videoData) {
            if (!is_array($videoData)) {
                continue;
            }

            $lessonVideo = null;
            if (!empty($videoData['id'])) {
                $lessonVideo = LessonVideo::where('lesson_id', $lesson->id)
                    ->where('id', (int) $videoData['id'])
                    ->first();
            }

            if (($videoData['delete'] ?? '0') === '1') {
                if ($lessonVideo) {
                    if ($lessonVideo->file_path) {
                        Storage::disk('public')->delete($lessonVideo->file_path);
                    }
                    $lessonVideo->delete();
                }

                continue;
            }

            $type = in_array(($videoData['type'] ?? 'upload'), $allowedTypes, true)
                ? $videoData['type']
                : 'upload';

            $filePath = $lessonVideo->file_path ?? null;
            if ($request->hasFile("videos.$index.file")) {
                if ($filePath) {
                    Storage::disk('public')->delete($filePath);
                }

                $filePath = $request->file("videos.$index.file")->store('lesson_videos', 'public');
            }

            if ($type !== 'upload') {
                if ($filePath) {
                    Storage::disk('public')->delete($filePath);
                }
                $filePath = null;
            }

            $submittedUrl = trim((string) ($videoData['url'] ?? ''));
            $url = $type === 'upload'
                ? ($submittedUrl !== '' ? $submittedUrl : ($lessonVideo->url ?? null))
                : $submittedUrl;

            $hasVideoSource = $type === 'upload'
                ? ($filePath || $url)
                : $url !== '';

            if (!$lessonVideo && !$hasVideoSource && blank($videoData['title'] ?? null)) {
                continue;
            }

            $lessonVideo = $lessonVideo ?: new LessonVideo(['lesson_id' => $lesson->id]);
            $lessonVideo->title = $videoData['title'] ?? null;
            $lessonVideo->type = $type;
            $lessonVideo->url = $url ?: null;
            $lessonVideo->file_path = $filePath;
            $lessonVideo->sort_order = $sortOrder;
            $lessonVideo->is_preview = isset($videoData['is_preview']) ? 1 : 0;
            $lessonVideo->save();

            $sortOrder++;
        }
    }

    private function extractVideoIdentifier(?string $url, string $type): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }

        if ($type === 'youtube') {
            if (preg_match('/(?:v=|\/)([a-zA-Z0-9_-]{11})/', $url, $matches)) {
                return $matches[1];
            }

            if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $url)) {
                return $url;
            }
        }

        if ($type === 'vimeo') {
            if (preg_match('/vimeo\.com\/(?:video\/)?([0-9]+)/', $url, $matches)) {
                return $matches[1];
            }

            if (preg_match('/^[0-9]+$/', $url)) {
                return $url;
            }
        }

        return '';
    }

    public function update(UpdateLessonsRequest $request, $id)
    {
        if (!Gate::allows('lesson_edit')) {
            return abort(401);
        }

        DB::beginTransaction();

        try {
            $slug = blank($request->slug) ? Str::slug($request->title) : $request->slug;

            if (Lesson::where('slug', $slug)->where('id', '!=', $id)->exists()) {
                return back()->withFlashDanger(__('alerts.backend.general.slug_exist'));
            }

            $lesson                    = Lesson::with('videos')->findOrFail($id);
            $lesson->update($request->except('downloadable_files', 'lesson_image', 'videos', 'media_type', 'video', 'video_file', 'lesson_start_date'));
            $lesson->slug              = $slug;
            $lesson->duration          = $request->duration;
            if ($request->has('lesson_start_date')) {
                if ($request->filled('lesson_start_date')) {
                    $submittedLessonDate = date('Y-m-d', strtotime($request->lesson_start_date));
                    $currentLessonDate = $lesson->lesson_start_date
                        ? date('Y-m-d', strtotime($lesson->lesson_start_date))
                        : null;

                    if ($submittedLessonDate !== $currentLessonDate) {
                        $lesson->lesson_start_date = date('Y-m-d H:i', strtotime($request->lesson_start_date));
                    }
                } else {
                    $lesson->lesson_start_date = null;
                }
            }
            $lesson->save();

            try {
                $notificationSettings = app(NotificationSettingsService::class);
                if ($notificationSettings->shouldNotify('lessons', 'lesson_updated', 'email')) {
                    $lessonCourse = Course::find($lesson->course_id);
                    LessonNotification::sendLessonUpdatedEmail(\Auth::user(), $lesson, $lessonCourse);
                    LessonNotification::createLessonUpdatedBell(\Auth::user(), $lesson, $lessonCourse);
                }
            } catch (\Exception $e) {
                Log::error('Failed to send lesson updated notification: ' . $e->getMessage());
            }

            if (!blank($request->media_type)) {
                $name  = $lesson->title . ' - video';
                $media = $lesson->mediavideo ?: new Media();

                if ($request->media_type !== 'upload') {
                    $url      = $request->video;
                    $videoId  = in_array($request->media_type, ['youtube', 'vimeo'])
                        ? $this->extractVideoIdentifier($request->video, $request->media_type)
                        : '';

                    $media->model_type = Lesson::class;
                    $media->model_id   = $lesson->id;
                    $media->name       = $name;
                    $media->url        = $url;
                    $media->type       = $request->media_type;
                    $media->file_name  = $videoId;
                    $media->size       = 0;
                    $media->save();
                }

                if ($request->media_type === 'upload' && \Illuminate\Support\Facades\Request::hasFile('video_file')) {
                    $file     = \Illuminate\Support\Facades\Request::file('video_file');
                    $filename = time() . '-' . $file->getClientOriginalName();

                    try {
                        $url = CustomHelper::uploadToS3($file, $filename);
                    } catch (Exception $e) {
                        throw new Exception('The video could not be uploaded.');

                    }

                    $media = Media::query()
                        ->where('model_type', Lesson::class)
                        ->where('model_id', $lesson->id)
                        ->first() ?? new Media();

                    $media->model_type = Lesson::class;
                    $media->model_id   = $lesson->id;
                    $media->name       = $name;
                    $media->url        = $url;
                    $media->aws_url    = $url;
                    $media->type       = $request->media_type;
                    $media->file_name  = $filename;
                    $media->size       = 0;
                    $media->save();
                }
            }

            $this->syncLessonVideos($request, $lesson);


            if ($request->hasFile('add_pdf')) {
                optional($lesson->mediaPDF)->delete();
            }

            $this->saveAllFiles($request, 'downloadable_files', Lesson::class, $lesson);

            $sequence = 1;
            if ($lesson->course->courseTimeline->count() > 0) {
                $sequence = $lesson->course->courseTimeline->max('sequence') + 1;
            }

            if ((int) $request->published === 1) {
                $timeline = CourseTimeline::where('model_type', Lesson::class)
                    ->where('model_id', $lesson->id)
                    ->where('course_id', $request->course_id)
                    ->firstOrNew([]);

                $timeline->course_id  = $request->course_id;
                $timeline->model_id   = $lesson->id;
                $timeline->model_type = Lesson::class;
                $timeline->save();
            }

            DB::commit();

            return redirect()
                ->route('admin.lessons.index', ['course_id' => $request->course_id])
                ->withFlashSuccess(__('alerts.backend.general.updated'));
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Lesson update failed: ' . $e->getMessage(), [
                'lesson_id' => $id,
                'request_video_type' => $request->media_type,
            ]);

            return back()->withFlashDanger('Error while updating...');
        }
    }

    public function show($id)
    {
        if (!Gate::allows('lesson_view')) {
            return abort(401);
        }

        $courses = Course::get()->pluck('title', 'id')->prepend('Please select', '');
        $tests   = Test::where('lesson_id', $id)->get();
        $lesson  = Lesson::findOrFail($id);

        return view('backend.lessons.show', compact('lesson', 'tests', 'courses'));
    }

    public function destroy($id)
    {
        if (!Gate::allows('lesson_delete')) {
            return abort(401);
        }

        $lesson = Lesson::findOrFail($id);
        $lesson->chapterStudents()->where('course_id', $lesson->course_id)->forceDelete();
        $lesson->delete();

        return back()->withFlashSuccess(__('alerts.backend.general.deleted'));
    }

    public function massDestroy(Request $request)
    {
        if (!Gate::allows('lesson_delete')) {
            return response()->json([
                'message' => 'You are not authorized to delete lessons.'
            ], 403);
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|distinct|exists:lessons,id',
        ]);

        $lessons = Lesson::whereIn('id', $validated['ids'])->get();

        if ($lessons->count() !== count($validated['ids'])) {
            return response()->json([
                'message' => 'One or more lessons are unavailable.'
            ], 422);
        }

        DB::transaction(function () use ($lessons) {
            foreach ($lessons as $lesson) {
                $lesson->chapterStudents()
                    ->where('course_id', $lesson->course_id)
                    ->forceDelete();

                $lesson->delete();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Selected lessons deleted successfully.',
            'deleted_count' => $lessons->count(),
        ]);
    }

    public function massUpdate(Request $request)
    {
        if (!Gate::allows('lesson_edit')) {
            return response()->json([
                'message' => 'You are not authorized to edit lessons.'
            ], 403);
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|distinct|exists:lessons,id',
            'published' => 'nullable|in:0,1',
            'free_lesson' => 'nullable|in:0,1',
            'duration' => 'nullable|integer|min:0',
        ]);

        $fields = collect([
            'published',
            'free_lesson',
            'duration',
        ])->filter(function ($field) use ($validated) {
            return array_key_exists($field, $validated)
                && $validated[$field] !== null
                && $validated[$field] !== '';
        });

        if ($fields->isEmpty()) {
            return response()->json([
                'message' => 'Please select at least one field to update.'
            ], 422);
        }

        $lessons = Lesson::whereIn('id', $validated['ids'])->get();

        if ($lessons->count() !== count($validated['ids'])) {
            return response()->json([
                'message' => 'One or more lessons are unavailable.'
            ], 422);
        }

        DB::transaction(function () use ($lessons, $fields, $validated) {
            foreach ($lessons as $lesson) {
                foreach ($fields as $field) {
                    $lesson->{$field} = $validated[$field];
                }

                $lesson->save();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Selected lessons updated successfully.',
            'updated_count' => $lessons->count(),
        ]);
    }


    public function bulkStatus(Request $request)
    {
        if (!Gate::allows('lesson_edit')) {
            return response()->json([
                'message' => 'You are not authorized to edit lessons.'
            ], 403);
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'required|integer|distinct|exists:lessons,id',
            'published' => 'required|in:0,1',
        ]);

        $lessons = Lesson::whereIn('id', $validated['ids'])->get();

        if ($lessons->count() !== count($validated['ids'])) {
            return response()->json([
                'message' => 'One or more lessons are unavailable.'
            ], 422);
        }

        DB::transaction(function () use ($lessons, $validated) {
            foreach ($lessons as $lesson) {
                $lesson->published = (int) $validated['published'];
                $lesson->save();
            }
        });

        return response()->json([
            'success' => true,
            'message' => $validated['published'] == 1
                ? 'Selected lessons published successfully.'
                : 'Selected lessons unpublished successfully.',
            'updated_count' => $lessons->count(),
        ]);
    }
    public function restore($id)
    {
        if (!Gate::allows('lesson_delete')) {
            return abort(401);
        }

        Lesson::onlyTrashed()->findOrFail($id)->restore();

        return back()->withFlashSuccess(trans('alerts.backend.general.restored'));
    }

    public function perma_del($id)
    {
        if (!Gate::allows('lesson_delete')) {
            return abort(401);
        }

        $lesson = Lesson::onlyTrashed()->findOrFail($id);

        if (File::exists(public_path('/storage/uploads/' . $lesson->lesson_image))) {
            File::delete(public_path('/storage/uploads/' . $lesson->lesson_image));
            File::delete(public_path('/storage/uploads/thumb/' . $lesson->lesson_image));
        }

        $lessonFile = Media::where('model_type', Lesson::class)->where('model_id', $lesson->id)->first();
        if ($lessonFile) {
            File::delete(public_path('/storage/uploads/' . $lessonFile->file_name));
        }

        $timelineStep = CourseTimeline::where('model_id', $id)
            ->where('course_id', $lesson->course->id)
            ->first();

        optional($timelineStep)->delete();

        $lesson->forceDelete();

        return back()->withFlashSuccess(trans('alerts.backend.general.deleted'));

    }
}
