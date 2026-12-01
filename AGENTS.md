# Repository Guidelines

## Project Structure & Module Organization
- `app/`: Laravel application code (controllers in `app/Http`, models in `app/Models`, services in `app/Services`).
- `routes/`: Route definitions (`web.php`, `api.php`).
- `resources/`: Frontend assets (`resources/js` for Vue/Inertia, `resources/css`, `resources/views`, `resources/images`).
- `database/`: Migrations, seeders, and factories.
- `tests/`: PHPUnit tests (`tests/Feature`, `tests/Unit`).
- `public/`: Public entrypoint and built assets.
- `config/`: Application configuration files.

## Build, Test, and Development Commands
- `composer setup`: Install dependencies, set up `.env`, run migrations, and build assets.
- `composer dev`: Run local server, queue listener, log tail, and Vite in parallel.
- `php artisan serve`: Run the Laravel dev server only.
- `php artisan migrate`: Run database migrations.
- `composer test`: Clear config cache and run the PHPUnit test suite.
- `npm run dev`: Start Vite in development mode.
- `npm run build`: Build production assets.
- `npm run preview`: Preview the production build on port 5173.

## Coding Style & Naming Conventions
- Indentation: 4 spaces (see `.editorconfig`); YAML uses 2 spaces.
- PHP formatting: use Laravel Pint (`vendor/bin/pint`) when touching PHP files.
- Vue components in `resources/js/Components` and `resources/js/Pages` follow PascalCase file names; keep composables/utilities in `resources/js/composables` and `resources/js/utils`.
- Prefer descriptive, domain-focused class names in `app/` (e.g., `PremiumFeatureService`).

## Testing Guidelines
- Framework: PHPUnit via `php artisan test` (invoked by `composer test`).
- Test placement: `tests/Feature/*Test.php` for HTTP/feature tests and `tests/Unit/*Test.php` for isolated logic.
- Add tests for new behavior; no explicit coverage threshold is enforced.

## Commit & Pull Request Guidelines
- Commit messages follow a lightweight Conventional Commits style: `feat: ...`, `refactor: ...`, `fix: ...`.
- Keep commits scoped and descriptive; avoid mixing refactors with behavior changes.
- PRs should include a short summary, testing notes, and screenshots for UI changes.
- Link related issues or tickets when available.

## Configuration Tips
- Copy `.env.example` to `.env` and set `APP_KEY` (`php artisan key:generate`) if not using `composer setup`.
- Ensure database credentials match your local environment before running migrations.
