<?php

namespace App\Http\Controllers\Api\MasterData\TemplateSurat;

use App\Http\Controllers\Controller;
use App\Models\MasterData\TemplateSurat;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;

class TemplateSuratController extends Controller
{
    public function index(Request $request)
    {
        $query = TemplateSurat::query();

        if ($request->filled('search')) {
            $query->where('nama_template', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('jenis_dokumen')) {
            $query->where('jenis_dokumen', $request->jenis_dokumen);
        }

        $data = $query
            ->latest()
            ->paginate($request->get('per_page', 10));

        return response()->json($data);
    }

    public function show($id)
    {
        $template = TemplateSurat::findOrFail($id);

        return response()->json($template);
    }

    public function store(Request $request)
    {

        $validated = $request->validate([
            'nama_template' => ['required', 'string', 'max:255'],
            'jenis_dokumen' => [
                'required',
                Rule::in([
                    'invoice',
                    'surat_jalan',
                    'tanda_terima',
                ]),
            ],
            'is_default' => ['nullable', 'boolean'],
            'template_file' => [
                'required',
                'file',
                'extensions:docx',
                'max:5120',
            ],
        ]);

        $file = $request->file('template_file');

        $path = $file->store(
            'template-surat',
            'public'
        );

        $template = TemplateSurat::create([
            'nama_template' => $validated['nama_template'],
            'jenis_dokumen' => $validated['jenis_dokumen'],
            'is_default' => $validated['is_default'] ?? false,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
        ]);

        return response()->json([
            'message' => 'Template berhasil dibuat',
            'data' => $template,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $template = TemplateSurat::findOrFail($id);

        $validated = $request->validate([
            'nama_template' => ['required', 'string', 'max:255'],
            'jenis_dokumen' => [
                'required',
                Rule::in([
                    'invoice',
                    'surat_jalan',
                    'tanda_terima',
                ]),
            ],
            'is_default' => ['nullable', 'boolean'],
            'template_file' => [
                'nullable',
                'file',
                'extensions:docx',
                'max:5120',
            ],
        ]);

        if (($validated['is_default'] ?? false) === true) {
            TemplateSurat::where(
                'jenis_dokumen',
                $validated['jenis_dokumen']
            )
                ->where('id', '!=', $template->id)
                ->update([
                    'is_default' => false,
                ]);
        }

        $updateData = [
            'nama_template' => $validated['nama_template'],
            'jenis_dokumen' => $validated['jenis_dokumen'],
            'is_default' => $validated['is_default'] ?? false,
        ];

        if ($request->hasFile('template_file')) {

            if (
                $template->file_path &&
                Storage::disk('public')->exists($template->file_path)
            ) {
                Storage::disk('public')->delete(
                    $template->file_path
                );
            }

            $file = $request->file('template_file');

            $path = $file->store(
                'template-surat',
                'public'
            );

            $updateData['file_name'] =
                $file->getClientOriginalName();

            $updateData['file_path'] =
                $path;
        }

        $template->update($updateData);

        return response()->json([
            'message' => 'Template berhasil diperbarui',
            'data' => $template->fresh(),
        ]);
    }

    public function destroy($id)
    {
        $template = TemplateSurat::findOrFail($id);

        if (
            $template->file_path &&
            Storage::disk('public')->exists($template->file_path)
        ) {
            Storage::disk('public')->delete(
                $template->file_path
            );
        }

        $template->delete();

        return response()->json([
            'message' => 'Template berhasil dihapus',
        ]);
    }
}
