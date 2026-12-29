# Agents.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

123view is a Symfony-based code review and commit notification application built with PHP 8.4+ and Symfony 7.4. It provides features for creating code reviews, managing commit notifications, and integrating with version control systems.

## Core Architecture

**Backend (PHP/Symfony):**
- **Namespace**: `DR\Review\` - all PHP classes use this base namespace
- **Entity Layer**: Domain entities in `src/Entity/` organized by feature (Review, Repository, User, etc.)
- **Controller Layer**: Split into `Api/` and `App/` controllers, with mail controllers in `Mail/`
- **Service Layer**: Business logic in `src/Service/` with feature-based organization
- **Repository Layer**: Doctrine repositories in `src/Repository/` following entity structure
- **Message/Event System**: Async messaging in `src/Message/` with handlers in `src/MessageHandler/`
- **Form Layer**: Symfony forms in `src/Form/` organized by domain

**Frontend (TypeScript/Stimulus):**
- **Assets**: TypeScript controllers in `assets/ts/controllers/`
- **Styling**: SCSS files in `assets/styles/` with theme support (dark/light)
- **Build System**: Symfony Reprise and Vite write assets to `public/build/`. Run `npm ci` before building.

## Development Commands

**Frontend Development:**
```bash
npm run dev         # Development build
npm run watch       # Watch mode for development
npm run build       # Type check and production build
npm run stylelint   # Lint SCSS files
npm run eslint      # Lint TypeScript files
```

**PHP Development:**
```bash
composer check          # Run all checks (PHPStan, PHPMD, PHPCS)
composer check:phpstan  # Static analysis
composer check:phpmd    # Mess detection
composer check:phpcs    # Code style check
composer fix:phpcbf     # Auto-fix code style
composer test           # Run all tests
composer test:unit      # Unit tests only
composer test:integration # Integration tests only
composer test:functional  # Functional tests only
```

> **Important:** The full test suite takes a very long time. Always run tests scoped to the files you changed.
> Use PHPUnit's `--filter` flag with a class or method name pattern, for example:
> ```bash
> vendor/bin/phpunit --testsuite unit --filter "CommentEventSubscriber|AddCommentController"
> ```
> Only fall back to `composer test:unit` (full suite) when you need broad regression coverage.

**Docker Environment:**
```bash
./bin/start.sh      # Start development environment
./bin/install.sh    # Run installation wizard
```

## Key Domain Concepts

**Code Reviews:**
- Reviews are created from specific revisions (commits)
- Support for attaching/detaching revisions
- Comment system with threading and reactions
- Reviewer workflow with accept/reject states

**Repositories:**
- Git repository integration with credential management
- Branch and revision tracking
- External tool integrations (GitLab, etc.)

**Notifications:**
- Rule-based commit notifications
- Frequency controls (hourly, daily, weekly)
- Filter system for including/excluding commits
- Email delivery with theme support

## Test Structure

Tests are organized in three directories:
- `tests/Unit/` - Isolated unit tests
- `tests/Integration/` - Integration tests with database
- `tests/Functional/` - Full application tests

Use the specific test suites when working on particular areas to speed up feedback loops.

See [`docs/agents/mock-expectations.md`](docs/agents/mock-expectations.md) for PHPUnit mock expectation rules, including `AllowMockObjectsWithoutExpectations`.

## Configuration Files

- `vite.config.mjs` - Frontend entries and Stimulus discovery
- `tsconfig.json` - TypeScript compiler settings
- `composer.json` - PHP dependencies and scripts
- `phpstan.neon` - Static analysis configuration
- `phpunit.xml.dist` - Test configuration

## Code Navigation and Refactoring

IMPORTANT: When applicable, prefer using phpstorm-index MCP tools for code navigation and refactoring.
