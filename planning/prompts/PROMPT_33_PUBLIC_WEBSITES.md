# PROMPT 33 — School websites, central public education website, directory, public map and onboarding applications

## 1. Purpose
Build the public layer:
- school public websites and microsites (§15.1–§15.3)
- AfroLandTech's central public education website (§15.5)
- the public school directory and profiles with moderation and an approved-only public map (§15.6)
- public onboarding information and applications (§15.7)

Every public page reads only from the publication store or the verification indexes (§15.10). The D-22 behaviour for cancelled schools is rendered here.

## 2. Architecture sections to review
§15 intro, §15.1, §15.2, §15.3, §15.5, §15.6, §15.7, §15.10, §8.8.1 (public map rules), §9.10.6 and D-22, §16.2 (unauthenticated access limits), §18.6, §24.1 (low bandwidth), §29.A.4, §12.6 (onboarding notifications), §26.2 (EV-12 map licence).

## 3. Implementation objectives
- Lightweight, server-rendered, school-branded sites with configurable pages.
- A central website with directory and search. Schools choose the profile fields to publish and AfroLandTech moderates them.
- Nothing private is ever public.
- Cancelled schools show a holding page and are listed as Inactive.

## 4. Detailed tasks
1. **School websites.**
   - Resolve the tenant from the school subdomain or custom domain (host → registry). Custom domains need verification and TLS (Prompt 43 handles certificates).
   - Pages (§15.2): Home (always present), About, Academics, Admissions, Student Life, Parents, Alumni, News, Gallery, Contact, Verify Documents (when the school issues documents). Each can be enabled, disabled, renamed or reordered.
   - Capabilities (§15.1): edit content (sanitised rich text), images and documents (FileStore; public variants only for explicitly published assets), menus, homepage sections, quick links, branding (logo, colours), social links, publish and unpublish.
   - Relationship (§15.3): the Admissions online application posts to Applicant & Admissions (Prompt 16); Verify Documents uses the school registry (Prompt 27); News can pull from the Notice Board where flagged (Prompt 29).
   - Website content is a school responsibility; AfroLandTech can unpublish content that breaches the rules.
2. **Publication store pipeline.** School-side drafts go through publication (the school's own approval for its own site), and approved snapshots are written to the publication store. Public controllers read **only** through `PublicationReader` (arch test from Prompt 04).
3. **Central public website (§15.5).**
   - Pages: home, directory and search, school profiles, county and district listings, categories and levels, onboarding information and application status, announcements and notices, news, calendars and events, approved statistics (published only after Ministry-level approval of the underlying aggregated figures, §15.5 and §8.6.1; empty until Prompt 34 publishes; labelled with period, source, coverage and completeness), resources and downloads, the verification page (Prompt 27), and the transfer status page (Prompt 28).
   - Content is managed by users with `public.content_edit`.
   - Pages are server-rendered with compressed images and no heavy scripts, within page-weight budgets.
4. **Directory and profiles (§15.6).**
   - Search and filters: name, code, county, district, level and category, with a list view always available.
   - Profile fields: the school selects the fields to publish (name and code, logo and photos, category, levels, county and district, location as an exact pin or approximate area per the school's choice, contact, description, mission and vision, leadership info if approved, facilities, programmes, admissions info, calendar, announcements, achievements, website and social links, approved statistics).
   - AfroLandTech moderation: approve, return with comments, or reject. Only the approved version is published, and publication records the approver and time.
5. **Public map.** Uses the Prompt 14 tiles and endpoint in **public mode**: only schools and fields approved for publication, plus the approximate-area option (rounded coordinates). **Disabled until EV-12 is closed**; the list view always works.
6. **Cancelled schools (D-22).** Render the holding/status page for cancelled tenants (state set in Prompt 13) and the Inactive directory badge. Normal content is never displayed. On reactivation, the approved profile and site are restored.
7. **Onboarding applications (§15.7).**
   - Public pages: how to join, information and documents required, AfroLandTech-defined requirements, process, contact.
   - Application form (rate-limited, bot-protected). It returns a reference number and a secure status code (hashed). Statuses: Received, Under Review, More Information Needed, Approved, Declined.
   - A status check page with minimal disclosure.
   - An application creates only a Draft onboarding record (Prompt 12); it **never** creates a tenant.
   - Notifications to the applicant contact.
8. **Privacy classes (§15.10).** Enforce the table: public only once approved; school-private, student-private, staff-private, AfroLandTech-internal and restricted governance data never public. Any item can be unpublished; publication is audited.
9. **Performance and SEO basics.** Caching of public pages (tenant-aware keys), compressed images, sitemap per site, no tracking scripts by default.

## 5. Required Claude Code agents
livewire-frontend-engineer (lead), ux-accessibility-designer, laravel-backend-engineer, security-engineer (public surface), code-reviewer.

## 6. Required skills
blade-livewire-tailwind, ux-accessibility, laravel-security, data-privacy, playwright-browser-testing, performance-testing.

## 7. Required external tools
An HTML sanitiser (e.g. symfony/html-sanitizer), image optimisation, Lighthouse, Playwright, axe.

## 8. Expected files and deliverables
`app/Modules/SchoolWebsite/**`, `app/Modules/PublicSite/**` (central), `app/Modules/Directory/**`, `app/Modules/PublicOnboarding/**`, Blade public layouts, moderation UI, docs, and a content editor guide.

## 9. Database changes
- Tenant: `website_settings`, `website_pages`, `website_sections`, `website_menus`, `website_assets`, `website_publications`.
- Central: `publications` (used), `profile_drafts`, `profile_moderation_events`, `public_pages`, `public_news`, `public_events`, `public_resources`, `onboarding_applications`, `onboarding_application_status_codes`, `custom_domains`.

## 10. Security requirements
- Sanitised content.
- Public reads only from the publication store.
- Rate limits and bot protection on forms and status checks.
- Hashed status codes.
- No PII in URLs.
- CSP headers.

## 11. Tenant isolation requirements
- Host → tenant resolution can't be spoofed into another tenant's draft or private data.
- Public pages never open tenant DB connections except through the school website renderer reading that tenant's published snapshot. Prefer the central publication store for directory data.
- Isolation tests on host-based resolution.

## 12. Automated tests
- Page configuration (enable, rename, reorder).
- Only published content is rendered.
- Unapproved profile fields never appear.
- Moderation workflow.
- Public map shows approved points and fields only, and is disabled when the EV-12 flag is off.
- D-22 holding page and Inactive badge, restored on reactivation.
- An application never creates a tenant; status code check and rate limits.
- Lighthouse performance budget on 3G.
- axe on public pages.
- Isolation.

## 13. Manual verification
Demo1 publishes its profile with an approximate location. A moderator approves it. Confirm the directory shows only the approved fields. Cancel demo3 and see the holding page.

## 14. Acceptance criteria
- AC1: School websites per §15.1–§15.3.
- AC2: Central website, directory and profiles with moderation per §15.5–§15.6, reading only from the publication store.
- AC3: Public onboarding per §15.7 (never auto-tenant).
- AC4: D-22 behaviour rendered.
- AC5: Public map gated by EV-12. Privacy classes enforced.

## 15. Dependencies on previous prompts
13, 14, 16, 27, 28, 29 Passed (may run in parallel with 31).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, a school website editor guide, a moderator runbook, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus Lighthouse scores.
