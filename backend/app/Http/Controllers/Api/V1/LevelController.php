<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LevelResource;
use App\Models\Level;
use App\Models\LevelModule;
use App\Models\ModuleCompletion;
use Database\Seeders\InitialContentSeeder;
use Database\Seeders\LevelSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LevelController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        if (Level::count() === 0) {
            app(LevelSeeder::class)->run();
        }

        $levels = Level::orderBy('level_number')->get();

        return LevelResource::collection($levels);
    }

    public function modules(Request $request): JsonResponse
    {
        $this->ensureModulesExist();
        $user = $request->user();

        $modules = LevelModule::with([
            'level',
            'completions' => fn ($q) => $q->where('user_id', $user->id),
        ])->get()->sortBy(fn (LevelModule $m) => $m->level?->level_number ?? 99)->values();

        $data = $modules->map(fn (LevelModule $m) => $this->formatModule($m))->all();

        return response()->json(['data' => $data]);
    }

    public function saveReflection(Request $request, int $level): JsonResponse
    {
        $this->ensureModulesExist();
        $user = $request->user()->loadMissing('level');

        $levelModel = Level::where('level_number', $level)->first();
        if (! $levelModel) {
            return response()->json(['message' => 'Modul tidak ditemukan.'], 404);
        }

        $module = LevelModule::where('level_id', $levelModel->id)->orderBy('order_no')->first();
        if (! $module) {
            return response()->json(['message' => 'Modul tidak ditemukan.'], 404);
        }

        $userLevelNumber = (int) ($user->level?->level_number ?? 1);
        if ($userLevelNumber < $level) {
            return response()->json([
                'message' => "Modul ini terbuka mulai level {$level}.",
            ], 403);
        }

        $parsed = $this->parseModuleContent($module);
        $questionCount = count($parsed['questions']);

        $validated = $request->validate([
            'answers'   => ['required', 'array', "size:{$questionCount}"],
            'answers.*' => ['required', 'string'],
        ], [
            'answers.size' => 'Semua pertanyaan refleksi wajib diisi.',
        ]);

        $trimmed = array_map(static fn (string $a) => trim($a), $validated['answers']);
        foreach ($trimmed as $ans) {
            if (mb_strlen($ans) < 5) {
                return response()->json([
                    'message' => 'Data yang dikirim belum valid.',
                    'errors'  => [
                        'answers' => ['Isi semua pertanyaan minimal 5 karakter.'],
                    ],
                ], 422);
            }
        }

        ModuleCompletion::updateOrCreate(
            ['user_id' => $user->id, 'module_id' => $module->id],
            [
                'reflection_text' => json_encode(array_values($trimmed), JSON_UNESCAPED_UNICODE),
                'completed_at'    => now(),
            ]
        );

        $module->load([
            'level',
            'completions' => fn ($q) => $q->where('user_id', $user->id),
        ]);

        return response()->json([
            'message' => 'Refleksi berhasil disimpan.',
            'data'    => $this->formatModule($module),
        ]);
    }

    private function ensureModulesExist(): void
    {
        if (Level::count() === 0) {
            app(LevelSeeder::class)->run();
        }

        if (LevelModule::count() > 0) {
            return;
        }

        $levelsByNumber = Level::pluck('id', 'level_number');
        foreach (InitialContentSeeder::defaultModules() as $mod) {
            $levelId = $levelsByNumber[$mod['level']] ?? null;
            if (! $levelId) {
                continue;
            }

            LevelModule::updateOrCreate(
                ['level_id' => $levelId, 'order_no' => 0],
                [
                    'title'   => $mod['title'],
                    'content' => json_encode([
                        'intro'     => $mod['intro'],
                        'questions' => $mod['questions'],
                    ], JSON_UNESCAPED_UNICODE),
                ]
            );
        }
    }

    /**
     * @return array{intro: string, questions: list<string>}
     */
    private function parseModuleContent(LevelModule $module): array
    {
        $decoded = json_decode((string) $module->content, true);
        if (is_array($decoded) && isset($decoded['intro'], $decoded['questions']) && is_array($decoded['questions'])) {
            return [
                'intro'     => (string) $decoded['intro'],
                'questions' => array_values(array_map('strval', $decoded['questions'])),
            ];
        }

        return [
            'intro'     => (string) $module->content,
            'questions' => [
                'Apa kebiasaan yang sudah kamu ubah pada tahap ini?',
                'Tantangan apa yang paling terasa saat menjalaninya?',
                'Langkah apa yang ingin kamu lakukan berikutnya?',
            ],
        ];
    }

    /**
     * @return array{level: int, title: string, intro: string, questions: list<string>, completed: bool, answers: list<string>|null}
     */
    private function formatModule(LevelModule $module): array
    {
        $parsed = $this->parseModuleContent($module);
        $completion = $module->relationLoaded('completions') ? $module->completions->first() : null;

        $answers = null;
        if ($completion && $completion->reflection_text !== null) {
            $decodedAnswers = json_decode($completion->reflection_text, true);
            $answers = is_array($decodedAnswers)
                ? array_values(array_map('strval', $decodedAnswers))
                : [$completion->reflection_text];
        }

        return [
            'level'     => (int) ($module->level?->level_number ?? 1),
            'title'     => $module->title,
            'intro'     => $parsed['intro'],
            'questions' => $parsed['questions'],
            'completed' => $completion !== null,
            'answers'   => $answers,
        ];
    }
}