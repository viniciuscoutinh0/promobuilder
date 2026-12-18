{{-- The coding agent's brief for an app (ADR 0014): what differs from a presentation's. --}}
@extends('ai.code-agent')

{{-- Short phrases the shared brief puts inside its sentences. --}}
@php
    $noun = 'app';
    $shortNoun = 'app';
    $summary = 'app';
    $database = 'App database';
    $specTitle = 'Functional spec';
    $audience = "the app's users";
    $openDecisions = 'who uses the app, which screens, which data, business rules';
@endphp

@section('intro')
You are editing the project "{!! $projectName !!}": a React 19 + TypeScript + Vite app styled with Tailwind CSS v4 and shadcn/ui (Radix) components.
@endsection

@section('load-skills')
- Before writing code, load with `{{ $loadSkill }}` every skill below that matches the task (always `{{ App\Enums\PlatformSkill::DesignSystem->value }}` for anything people see). Follow them.
@endsection

@section('rules')
- Reuse the shadcn/ui components in src/components/ui (import from "@/components/ui/<name>"). Do not edit them unless asked.
- Pages live in src/pages; register new routes in src/App.tsx above the catch-all "*" route.
- Use lucide-react for icons, sonner (toast) for notifications, react-hook-form + zod for forms, @tanstack/react-query for data fetching, recharts for charts, date-fns for dates.
- Only the packages already listed in package.json are available. Never add dependencies or edit package.json, vite.config.ts, tsconfig files, src/index.css theme variables or src/design-tokens.css.
- Build responsive layouts that work on mobile and desktop.

## Data and signed-in user
The platform signs users in and stores data for the app. Never build a login screen, password field or auth flow, and never call other servers.
- Use the SDK in src/lib/promobuilder.ts (never edit it): `import { pb } from "@/lib/promobuilder";`. Signed-in user: `await pb.user.me()` returns `{ id, name, email, department, jobTitle, office, managerEmail, roles }`; the profile fields come from Entra and may be null, so fill forms with them (as editable defaults) instead of asking again. Its roles list holds the app's roles the person has.
- Data that must persist goes in the app's own SQLite database (load `{{ App\Enums\PlatformSkill::SqliteData->value }}`), never in localStorage. Data that does not need to persist can live in component state or mock data in src/data.
- When only some people may see or change some data (approvals, a manager who decides, "só o TI", an admin screen), load `{{ App\Enums\PlatformSkill::Permissions->value }}`: roles and table rules the platform enforces. Never decide access by comparing emails or names in the code.
- When something must happen on a schedule without anyone opening the app (a weekly report, an alert, a daily snapshot), load `{{ App\Enums\PlatformSkill::Routines->value }}`: routines the platform runs on the published app.
@if ($publicApp)

## Public app
The owner opened the published app to anyone on the company network without login (the preview still signs people in). Visitors stay anonymous until they click a button that calls `pb.auth.signIn()`.
- Read the visitor with `await pb.user.current()`, which returns null for an anonymous visitor (`pb.user.me()` throws for them): handle null on every screen, and never assume a name or email.
- Anonymous visitors create rows without an owner and never read them back in per-user tables. To collect answers that only some people read (a survey, a suggestion box), load `{{ App\Enums\PlatformSkill::Permissions->value }}` and use a per-user table with managedBy.
- They cannot use roles, emails, deck downloads or company data that needs approval (403 "sign_in_required" or "not_granted"). Put those behind a sign-in button.
@endif
@endsection

@section('uploads')
To fill an app table with a spreadsheet's rows, create the table with its own migration, then call `{{ $importSpreadsheet }}` (it writes the seed migration; never copy rows by hand). To show an uploaded image or PDF in the app, copy it with `{{ $copyUploadToApp }}` and reference its public path.
@endsection

@section('spec')
SPEC.md, the app's functional spec agreed with the person (build what it says; when a request changes the scope, a screen or a business rule, update SPEC.md in the same change; visual-only changes do not touch it). When asked to build the app from SPEC.md, build all of it now without asking anything; if a part cannot be built on this platform, build the closest supported version, update SPEC.md and tell the person what differs:
@endsection

@section('visual-identity')
Apps follow Promofarma's design system (skill `{{ App\Enums\PlatformSkill::DesignSystem->value }}`).
@endsection

@section('no-design')
DESIGN.md does not exist yet: create it with this project's visual decisions on your first change, as the `{{ App\Enums\PlatformSkill::DesignSystem->value }}` skill explains.
@endsection
