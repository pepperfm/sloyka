<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;

final class TaskController extends Controller
{
    /** @return array{id:int,title:string,completed:bool,created_at:string} */
    private function wire(object $row): array
    {
        $id = filter_var($row->id, FILTER_VALIDATE_INT);
        if (!is_int($id) || $id < 1 || $id > 9007199254740991 || !is_bool($row->completed)) {
            throw new \LogicException('Invalid task record.');
        }

        return [
            'id' => $id,
            'title' => $row->title,
            'completed' => $row->completed,
            'created_at' => (new DateTimeImmutable($row->created_at))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s\\Z'),
        ];
    }

    private function id(string $id): int
    {
        abort_unless(preg_match('/^[1-9][0-9]*$/D', $id) === 1
            && strlen($id) <= 16 && (strlen($id) < 16 || strcmp($id, '9007199254740991') <= 0), 404);

        return (int) $id;
    }

    public function index(): Response
    {
        return Inertia::render('Tasks/Index', ['tasks' => DB::table('tasks')->orderBy('id')->get()->map($this->wire(...))->all()]);
    }

    public function show(string $id): Response
    {
        $row = DB::table('tasks')->where('id', $this->id($id))->first();
        abort_if($row === null, 404);

        return Inertia::render('Tasks/Show', ['task' => $this->wire($row)]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->isJson()) {
            try {
                $body = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                abort(400);
            }
            abort_unless($body instanceof \stdClass, 400);
            $title = $body->title ?? null;
        } else {
            abort_unless(str_starts_with((string) $request->header('Content-Type'), 'application/x-www-form-urlencoded'), 415);
            $title = $request->request->all()['title'] ?? null;
        }
        // Match the frozen profile exactly, not Laravel's default trimming.
        if (is_string($title) && preg_match('//u', $title) === 1) {
            $space = '[\\x{0009}-\\x{000D}\\x{0020}\\x{0085}\\x{00A0}\\x{1680}\\x{2000}-\\x{200A}\\x{2028}\\x{2029}\\x{202F}\\x{205F}\\x{3000}]';
            $title = preg_replace('/^' . $space . '+|' . $space . '+$/uD', '', $title);
        }
        $validator = Validator::make(['title' => $title], [
            'title' => ['bail', 'required', 'string', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (preg_match('//u', $value) !== 1 || str_contains($value, "\0")) {
                    $fail('Enter valid UTF-8 text.');
                } elseif (mb_strlen($value, 'UTF-8') > 120) {
                    $fail('Use at most 120 characters.');
                }
            }],
        ]);
        if ($validator->fails()) {
            throw (new \Illuminate\Validation\ValidationException($validator))->redirectTo(route('tasks.index'));
        }
        $input = $validator->validated();
        $id = DB::table('tasks')->insertGetId(['title' => $input['title']]);

        return redirect()->route('tasks.show', ['id' => $id], 303);
    }

    public function complete(string $id): RedirectResponse
    {
        $id = $this->id($id);
        abort_unless(DB::table('tasks')->where('id', $id)->update(['completed' => true]) === 1, 404);

        return redirect()->route('tasks.show', ['id' => $id], 303);
    }
}
