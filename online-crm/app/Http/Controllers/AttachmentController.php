<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\RecordAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AttachmentController extends Controller
{
    public function index(Request $request, string $type, int $id, RecordAccess $access)
    {
        $record = $access->resolve($type, $id, $request->user());

        return view('documents.index', ['record' => $record, 'type' => $type, 'attachments' => DB::table('attachments')->where('subject_type', $type)->where('subject_id', $id)->latest()->paginate(20)]);
    }

    public function store(Request $request, string $type, int $id, RecordAccess $access, AuditService $audit)
    {
        $record = $access->resolve($type, $id, $request->user(), true);
        $data = $request->validate(['document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240']]);
        $file = $data['document'];
        $path = $file->store('documents', 'local');
        try {
            DB::transaction(function () use ($file, $path, $type, $id, $audit, $record) {
                DB::table('attachments')->insert(['subject_type' => $type, 'subject_id' => $id, 'name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255), 'path' => $path, 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                $audit->record('document.uploaded', $record, ['file' => $path]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return back()->with('notice', 'Document stored privately.');
    }

    public function download(Request $request, int $attachment, RecordAccess $access)
    {
        $file = DB::table('attachments')->find($attachment);
        abort_unless($file, 404);
        $access->resolve($file->subject_type, $file->subject_id, $request->user());
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        return Storage::disk('local')->download($file->path, $file->name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
