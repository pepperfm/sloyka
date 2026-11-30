"""Reproducible A3/A4 source changes; only call on independently copied A2."""
from pathlib import Path
import hashlib
import json

PROFILE = Path(__file__).resolve().parents[1]
UP = "ALTER TABLE tasks ADD COLUMN priority text; UPDATE tasks SET priority = 'normal'; ALTER TABLE tasks ALTER COLUMN priority SET NOT NULL; ALTER TABLE tasks ADD CONSTRAINT tasks_priority_check CHECK (priority IN ('low', 'normal', 'high'));"
DOWN = "ALTER TABLE tasks DROP COLUMN priority;"

def replace(app, file, old, new):
    path = app / file
    source = path.read_text()
    if source.count(old) != 1:
        raise AssertionError(f"Change target drift: {file}: {old[:80]}")
    path.write_text(source.replace(old, new, 1))

def create(app, file, content):
    path = app / file
    with path.open("x") as handle:
        handle.write(content)

def verify_base(variant, app):
    entry = json.loads((PROFILE / "baselines/a2-manifest.json").read_text())[variant]
    actual = {file: hashlib.sha256((app / file).read_bytes()).hexdigest() for file in entry["files"]}
    if actual != entry["files"] or hashlib.sha256(json.dumps(actual, sort_keys=True).encode()).hexdigest() != entry["sourceDigest"]:
        raise AssertionError("Experiment A2 baseline drift: " + variant)
    return entry["sourceDigest"]

def framework_a3(app):
    r = lambda file, old, new: replace(app, "src/" + file, old, new)
    r("CreateTaskInput.php", "public string $title)", "public string $title, public string $priority)")
    r("CreateTaskInput.php", "array{title: string}", "array{title: string}|array{priority: string}")
    r("CreateTaskInput.php", "validate(mixed $raw)", "validate(mixed $raw, mixed $priority)")
    r("CreateTaskInput.php", "return new self($title);", """if (!in_array($priority, ['low', 'normal', 'high'], true)) {
            return ['priority' => 'Choose a priority.'];
        }

        return new self($title, $priority);""")
    r("TaskController.php", "$payload['title'] ?? null)", "$payload['title'] ?? null, $payload['priority'] ?? null)")
    r("TaskData.php", "public bool $completed = false", "public bool $completed, public string $priority")
    for f in ("TaskData.php", "IndexProps.php", "ShowProps.php"):
        r(f, "completed: bool}", "completed: bool, priority: string}")
    r("TaskData.php", "'completed' => $this->completed]", "'completed' => $this->completed, 'priority' => $this->priority]")
    r("TaskStore.php", "id, title, completed, created_at", "id, title, completed, created_at, priority")
    r("TaskStore.php", "tasks (title) VALUES (:title)", "tasks (title, priority) VALUES (:title, :priority)")
    r("TaskStore.php", "['title' => $input->title]", "['title' => $input->title, 'priority' => $input->priority]")
    r("TaskStore.php", "['title' => ParameterType::STRING]", "['title' => ParameterType::STRING, 'priority' => ParameterType::STRING]")
    r("TaskStore.php", "|| !is_bool($row['completed']", "|| !in_array($row['priority'] ?? null, ['low', 'normal', 'high'], true)\n            || !is_bool($row['completed']")
    r("TaskStore.php", "$row['completed']);", "$row['completed'], $row['priority']);")
    create(app, "migrations/Version20261130000200.php", """<?php

declare(strict_types=1);

namespace Example\\Tasks\\Migrations;

use Doctrine\\DBAL\\Schema\\Schema;
use Doctrine\\Migrations\\AbstractMigration;

final class Version20261130000200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
""" + "\n".join("        $this->addSql("+json.dumps(statement)+" );" for statement in UP.rstrip(";").split("; ")) + """
    }

    public function down(Schema $schema): void
    {
        $this->addSql('""" + DOWN + """');
    }
}
""")
    r("Pages/Tasks/Index.vue", "useForm<FormState>({ title: '' })", "useForm<FormState>({ title: '', priority: '' })")
    ui(app, "src/Pages/Tasks", "form", "form.errors.priority ?? props.errors.priority")

def ui(app, pages, state, error):
    index, show = pages + "/Index.vue", pages + "/Show.vue"
    if pages.startswith("app/"):
        index, show = pages + "/index.vue", pages + "/[id].vue"
    path = app / index
    source = path.read_text()
    marker = '<UButton type="submit"'
    if source.count(marker) != 1:
        raise AssertionError("Form button drift")
    field = f'''<UFormField label="Priority" name="priority" :error="{error}">
          <USelect v-model="{state}.priority" :items="['low', 'normal', 'high']" placeholder="Choose a priority" class="w-full" />
        </UFormField>
        '''
    path.write_text(source.replace(marker, field + marker, 1))
    replace(app, index, "{{ task.completed ? 'Completed' : 'Open' }}</UBadge>", "{{ task.completed ? 'Completed' : 'Open' }}</UBadge>\n            <UBadge color=\"neutral\" variant=\"subtle\">{{ task.priority }}</UBadge>")
    replace(app, show, "{{ task.completed ? 'Completed' : 'Open' }}</p>", "{{ task.completed ? 'Completed' : 'Open' }}</p>\n        <p data-testid=\"priority\">{{ task.priority.trim() }}</p>")

def laravel_a3(app):
    file = "app/Http/Controllers/TaskController.php"
    r = lambda old, new: replace(app, file, old, new)
    r("created_at:string}", "created_at:string,priority:string}")
    r("'completed' => $row->completed,", "'completed' => $row->completed,\n            'priority' => $row->priority,")
    r("$title = $body->title ?? null;", "$title = $body->title ?? null;\n            $priority = $body->priority ?? null;")
    r("$title = $request->request->all()['title'] ?? null;", "$title = $request->request->all()['title'] ?? null;\n            $priority = $request->request->all()['priority'] ?? null;")
    r("Validator::make(['title' => $title], [", "Validator::make(['title' => $title, 'priority' => $priority], [\n            'priority' => ['bail', 'required', 'string', 'in:low,normal,high'],")
    r("['title' => $input['title']]", "['title' => $input['title'], 'priority' => $input['priority']]")
    replace(app, "resources/js/types.ts", "created_at: string", "created_at: string\n  priority: string")
    replace(app, "resources/js/Pages/Tasks/Index.vue", "useForm({ title: '' })", "useForm<{ title: string; priority: string }>({ title: '', priority: '' })")
    create(app, "database/migrations/2026_11_30_000002_add_priority.php", """<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;

return new class extends Migration {
    public function up(): void
    {
""" + "\n".join("        DB::statement("+json.dumps(statement)+" );" for statement in UP.rstrip(";").split("; ")) + """
    }

    public function down(): void
    {
        DB::statement('""" + DOWN + """');
    }
};
""")
    ui(app, "resources/js/Pages/Tasks", "form", "form.errors.priority")

def nuxt_a3(app):
    file = "server/utils/database.ts"
    r = lambda old, new: replace(app, file, old, new)
    r("created_at: Date", "created_at: Date\n  priority: string")
    r("title: row.title, completed:", "title: row.title, priority: row.priority, completed:")
    r("created_at FROM tasks ORDER", "created_at, priority FROM tasks ORDER")
    r("created_at FROM tasks WHERE", "created_at, priority FROM tasks WHERE")
    r("createTask(title: string)", "createTask(title: string, priority: string)")
    r("tasks(title) VALUES ($1) RETURNING id,title,completed,created_at', [title]", "tasks(title,priority) VALUES ($1,$2) RETURNING id,title,completed,created_at,priority', [title,priority]")
    replace(app, "server/utils/title.ts", "z.object({", "z.object({\n  priority: z.enum(['low', 'normal', 'high']),")
    replace(app, "server/api/tasks/index.post.ts", "errors: { title: result.error.issues[0]?.message ?? 'Enter a title.' }", "errors: Object.fromEntries(result.error.issues.map(issue => [String(issue.path[0]), issue.message]))")
    replace(app, "server/api/tasks/index.post.ts", "createTask(result.data.title)", "createTask(result.data.title, result.data.priority)")
    create(app, "migrations/202611300002_add_priority.js", "export const up = pgm => pgm.sql(\"" + UP + "\")\nexport const down = pgm => pgm.sql(\"" + DOWN + "\")\n")
    file = "app/pages/tasks/index.vue"
    r = lambda old, new: replace(app, file, old, new)
    r("reactive({ title: '' })", "reactive<{ title: string; priority: string }>({ title: '', priority: '' })")
    r("const titleError = ref('')", "const titleError = ref('')\nconst priorityError = ref('')")
    r("titleError.value = ''", "titleError.value = ''\n  priorityError.value = ''")
    r("errors?: { title?: string }", "errors?: { title?: string; priority?: string }")
    r("if (failure.statusCode === 422) titleError.value = failure.data?.data?.errors?.title ?? 'Enter a title.'", "if (failure.statusCode === 422) {\n      titleError.value = failure.data?.data?.errors?.title ?? ''\n      priorityError.value = failure.data?.data?.errors?.priority ?? ''\n    }")
    ui(app, "app/pages/tasks", "state", "priorityError || undefined")

A3 = {"framework": framework_a3, "laravel": laravel_a3, "nuxt": nuxt_a3}

def replace_count(app, file, old, new, count):
    path = app / file
    source = path.read_text()
    if source.count(old) != count:
        raise AssertionError(f"Change target drift: {file}: {old[:80]}")
    path.write_text(source.replace(old, new))

def a4_server(variant, app):
    if variant == "framework":
        replace(app, "routes.php", "get('/tasks/{id}'", "get('/work/{id}'")
        replace(app, "routes.php", "name('tasks.show')", "name('work.show')")
        replace(app, "src/TaskController.php", "toRoute('tasks.show'", "toRoute('work.show'")
        replace(app, "type-exports.php", "'tasks.show'", "'work.show'")
        replace(app, "src/TaskPageRenderer.php", "=== 'tasks.show'", "=== 'work.show'")
    elif variant == "laravel":
        replace(app, "routes/web.php", "get('/tasks/{id}'", "get('/work/{id}'")
        replace(app, "routes/web.php", "name('tasks.show')", "name('work.show')")
        replace_count(app, "app/Http/Controllers/TaskController.php", "route('tasks.show'", "route('work.show'", 2)
    else:
        source = app / "app/pages/tasks/[id].vue"
        target = app / "app/pages/work/[id].vue"
        target.parent.mkdir()
        source.rename(target)
        # Nuxt's SPA fallback returns HTTP 200 for a removed page.
        # Keep the API paths untouched; explicitly retire the old page URL.
        create(app, "server/middleware/02-retired-task-page.ts", r"""export default defineEventHandler(event => {
  const path = event.node.req.url?.split('?')[0] ?? ''
  if (/^\/tasks\/[^/]+\/?$/.test(path)) {
    throw createError({ statusCode: 404 })
  }
})
""")
        replace(app, "app/pages/work/[id].vue", "useRoute('tasks-id')", "useRoute('work-id')")

def a4_repair(variant, app):
    if variant == "framework":
        replace(app, "src/Pages/Tasks/Index.vue", "route('tasks.show'", "route('work.show'")
    elif variant == "laravel":
        replace(app, "resources/js/Pages/Tasks/Index.vue", "import { show, store } from '../../routes/tasks'", "import { store } from '../../routes/tasks'\nimport { show } from '../../routes/work'")
    else:
        replace_count(app, "app/pages/tasks/index.vue", "name: 'tasks-id'", "name: 'work-id'", 2)

A4_MISSING = {
    "framework": ("src/Pages/Tasks/Index.vue", "route('work.show', { id: task.id })", "route('work.show')"),
    "laravel": ("resources/js/Pages/Tasks/Index.vue", "show(task.id).url", "show().url"),
    "nuxt": ("app/pages/tasks/index.vue", "name: 'work-id', params: { id: task.id }", "name: 'work-id', params: {}"),
}
