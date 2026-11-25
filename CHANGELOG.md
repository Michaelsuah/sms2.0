# Changelog

## Unreleased

### Prompt 00 — Laravel project and Docker development environment
- Laravel 13 project with Livewire 4, Tailwind and Vite.
- Development and isolated test stacks: PHP-FPM, Nginx, MySQL 8.4, Redis, queue, scheduler, Vite, Mailpit.
- Central database, three empty demo tenant databases and a least-privilege database user.
- Pest, Pint and Larastan (level 5) behind `make test`; live stack checks behind `make verify`.
