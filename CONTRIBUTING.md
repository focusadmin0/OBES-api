# Team Rules – OBE and Scheduler System

> **Jira:** E1-S3-T2 – Write team rules: branch names with Jira key, PR review, Form Requests / API Resources / Policies
> Everyone follows these rules. To change a rule, raise it in stand-up or retro, then update this file in a pull request.

---

## 1. Branches

| Branch | What it holds | Who can push |
|---|---|---|
| `main` | Stable code, merged at the end of each sprint | Nobody directly. Pull request from `develop` only |
| `develop` | Finished work for the current sprint | Nobody directly. Pull requests from feature branches only |
| `feature/...` | One Jira task in progress | The person working on that task |
| `fix/...` | A bug fix | The person fixing it |

### Branch names must start with the Jira key

```
feature/OBES-15-terms-migration
feature/OBES-42-login-endpoint
fix/OBES-77-room-conflict-check
```

- Format: `type/JIRAKEY-short-description`
- Use lowercase words joined by `-`, and keep it under about 50 characters.
- One branch = one Jira task (a subtask, or a small story).
- Always branch from the latest `develop`:

```bash
git checkout develop
git pull
git checkout -b feature/OBES-15-terms-migration
```

Putting the Jira key in the branch name, commits and PR title lets Jira link them to the work item automatically, once the Jira–GitHub integration is connected.

---

## 2. Commits

```
OBES-15 Add terms migration
OBES-15 Add Term model and factory
OBES-42 Return 422 on wrong password
```

- Start every commit message with the Jira key.
- Write in the present tense: "Add", "Fix", "Remove" (not "Added").
- Make small commits that each do one thing.
- Never commit `.env`, passwords, API keys or `vendor/` / `node_modules/`.

---

## 3. Pull requests (PRs)

### Before you open a PR

- [ ] Your branch is up to date with `develop` (`git pull origin develop`, then fix any conflicts)
- [ ] `php artisan test` passes
- [ ] `./vendor/bin/pint` has been run (code style)
- [ ] New migrations run cleanly with `php artisan migrate:fresh --seed`
- [ ] No `dd()`, `dump()`, `var_dump()` or commented-out code left behind

### PR title and description

- **Title:** `OBES-15 Add terms migration and model`
- **Description:** what changed, how to test it, and screenshots for UI work. Use this template:

```markdown
## What
Short summary of the change.

## Jira
OBES-15

## How to test
1. php artisan migrate:fresh --seed
2. GET /api/v1/terms -> returns the seeded terms

## Notes
Anything the reviewer should know.
```

### Review rules

- Every PR needs **at least 1 approval** from a teammate before merging. The author never approves their own PR.
- Reviewers respond within **1 working day**.
- Keep PRs small: aim for **under about 400 changed lines**. Split bigger work into several PRs.
- Use **Squash and merge** into `develop`, so each Jira task becomes one commit. Use a normal merge for `develop` → `main`.
- Delete the feature branch after merging.
- After merging, move the Jira card to **Done** only once its acceptance criteria pass.

### What reviewers check

- [ ] It does what the Jira task and acceptance criteria say
- [ ] Validation is in a **Form Request**, not in the controller
- [ ] Responses go through an **API Resource**
- [ ] Access is checked with a **Policy** (or role middleware for whole route groups)
- [ ] There are tests for the main success case and at least one failure case (422, 403 or 404)
- [ ] Names follow section 5
- [ ] No secrets, no debug code, no unrelated changes

---

## 4. Laravel API rules

Every endpoint uses the same three building blocks. Controllers stay thin: they call these, and nothing else does validation, formatting or permission checks.

| Job | Use | Make it with |
|---|---|---|
| Validate input | **Form Request** | `php artisan make:request StoreTermRequest` |
| Shape the JSON output | **API Resource** | `php artisan make:resource TermResource` |
| Check who may do it | **Policy** | `php artisan make:policy TermPolicy --model=Term` |
| Business logic used in more than one place | **Service class** in `app/Services` | Create the file by hand |

### 4.1 Form Requests (validation)

- One Form Request per write action: `StoreTermRequest`, `UpdateTermRequest`.
- All rules go in `rules()`; never call `$request->validate()` inside a controller.
- Use only `$request->validated()` when saving, never `$request->all()`.
- Leave `authorize()` returning `true` and check permissions in the Policy instead.

```php
// app/Http/Requests/StoreTermRequest.php
public function authorize(): bool
{
    return true; // permission is checked by TermPolicy
}

public function rules(): array
{
    return [
        'school_year' => ['required', 'string', 'regex:/^\d{4}-\d{4}$/'],
        'semester'    => ['required', 'in:first,second,summer'],
        'start_date'  => ['required', 'date'],
        'end_date'    => ['required', 'date', 'after:start_date'],
    ];
}
```

### 4.2 API Resources (output)

- Every response that returns a model goes through a Resource. Never return a model or `->toArray()` directly.
- Return only the fields the frontend needs; never return passwords, tokens or `remember_token`.
- Lists use `TermResource::collection($terms)` with pagination (`->paginate(20)`).
- Use `whenLoaded()` for relationships, so they only appear when eager-loaded.

```php
// app/Http/Resources/TermResource.php
public function toArray(Request $request): array
{
    return [
        'id'          => $this->id,
        'school_year' => $this->school_year,
        'semester'    => $this->semester,
        'start_date'  => $this->start_date?->toDateString(),
        'end_date'    => $this->end_date?->toDateString(),
        'is_active'   => $this->is_active,
    ];
}
```

### 4.3 Policies (permissions)

- One Policy per model: `TermPolicy`, `SyllabusPolicy`, `SchedulePolicy`.
- Policy methods use roles and permissions from spatie/laravel-permission, for example `$user->hasRole('Registrar')` or `$user->can('schedules.approve')`.
- Record-level rules also go here, for example: a faculty member can only edit their own syllabus.
- Every controller action that reads or changes data calls the policy.

```php
// app/Policies/SyllabusPolicy.php
public function update(User $user, Syllabus $syllabus): bool
{
    return $syllabus->faculty->user_id === $user->id
        && in_array($syllabus->status, ['draft', 'returned']);
}
```

### 4.4 Putting it together: a controller

```php
// app/Http/Controllers/Api/V1/TermController.php
use Illuminate\Support\Facades\Gate;

public function index()
{
    Gate::authorize('viewAny', Term::class);

    return TermResource::collection(Term::latest()->paginate(20));
}

public function store(StoreTermRequest $request)
{
    Gate::authorize('create', Term::class);

    $term = Term::create($request->validated());

    return (new TermResource($term))->response()->setStatusCode(201);
}

public function update(UpdateTermRequest $request, Term $term)
{
    Gate::authorize('update', $term);

    $term->update($request->validated());

    return new TermResource($term);
}
```

### 4.5 Routes and responses

- All API routes live in `routes/api.php` under the `/api/v1` prefix, protected by `auth:sanctum`.
- Use `Route::apiResource()` for standard CRUD.
- Use the same status codes everywhere:

| Situation | Status | Body |
|---|---|---|
| Read OK | 200 | `{ "data": ... }` |
| Created | 201 | `{ "data": ... }` |
| Deleted | 204 | empty |
| Not logged in | 401 | `{ "message": "Unauthenticated." }` |
| Not allowed | 403 | `{ "message": "This action is unauthorized." }` |
| Not found | 404 | `{ "message": "..." }` |
| Validation failed | 422 | `{ "message": "...", "errors": { "field": ["..."] } }` |

Lists also include Laravel's `links` and `meta` pagination keys.

---

## 5. Naming conventions

| Thing | Rule | Example |
|---|---|---|
| Tables | snake_case, plural | `class_offerings`, `course_outcomes` |
| Pivot tables | the two names, singular | `faculty_courses`, `peo_po` |
| Columns | snake_case | `school_year`, `is_active` |
| Foreign keys | `singular_table_id` | `term_id`, `course_outcome_id` |
| Booleans | start with `is_` / `has_` | `is_locked`, `is_active` |
| Models | PascalCase, singular | `ClassOffering`, `CourseOutcome` |
| Controllers | `ModelController` in `Api/V1` | `Api/V1/TermController` |
| Form Requests | `Store` / `Update` + model + `Request` | `StoreTermRequest` |
| Resources | model + `Resource` | `TermResource` |
| Policies | model + `Policy` | `TermPolicy` |
| Routes (URLs) | kebab-case, plural | `/api/v1/class-offerings` |
| JSON keys | snake_case, same as columns | `school_year` |

---

## 6. Database and migrations

- Follow the ERD. If a table or column needs to change, update the ERD doc in the same PR.
- **Never edit a migration that is already in `develop`.** Write a new migration that changes the table instead.
- Every new table gets a factory, and the demo seeder is updated when the change affects demo data.
- Add foreign keys with `->constrained()` and pick `cascadeOnDelete()` or `restrictOnDelete()` on purpose.

---

## 7. Tests

- Every endpoint has feature tests for at least:
  - the success case (200/201/204)
  - validation failure (422)
  - wrong role (403)
- Tests use the `RefreshDatabase` trait and run on the test database (`obe_scheduler_test`).
- Never merge with failing tests.

---

## 8. Sign-off

Each member reads these rules and signs below.

| Name | Read and agreed on |
|---|---|
| | |
| | |
| | |
| | |
| | |
