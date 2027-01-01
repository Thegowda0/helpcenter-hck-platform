# Support Agent Workspace Redesign — v0.2.75

## Purpose

Replace the patch-style Support Agent admin page with a coherent staff-management workspace. This is one Support Agent area inside the existing HelpCenter / HCK platform. Manager functionality must live inside this area; do not create a separate top-level Support Operations section for managers.

The current v0.2.74 work is a partial foundation only. It is not the acceptance baseline for the completed workspace.

## 1. Workspace shell and navigation

Build a dedicated SaaS-style workspace shell scoped to Support Agent:

- Overview
- Create Agents & Roles
- Agent Directory
- Teams & Management
- Announcements
- Bug Reports

Use a persistent left navigation on desktop and an accessible compact drawer on mobile. The main content panel renders only the selected view. Navigation must not render every section in one long page, must not jump to anchor links, and must not show the Overview briefly before the selected view. Keep the existing Support Operations navigation outside this page untouched.

The shell includes page title, concise context, selected navigation state, responsive mobile navigation, and a consistent toolbar/action pattern. Reuse the plugin's existing typography/icon system and design tokens where appropriate; do not copy CSS globally or alter unrelated admin screens.

## 2. Overview

Provide a real operational landing view with current, separately calculated information:

- Total support agents and managers.
- Available, offline, busy and queue-excluded counts.
- Agents by manager/team.
- HelpCenter workload and capacity.
- HCK Ticket workload and capacity.
- Unassigned HelpCenter conversations and unassigned HCK tickets.
- Pending follow-ups.
- New/in-review bug reports.
- Recent manager, role, assignment and queue-participation activity.

HelpCenter and HCK figures must remain separate. A count from one product must never be added into the other product's capacity calculation.

## 3. Create Agents & Roles

Keep agent creation intentionally simple. The only new manager/team field in the agent creation form is one mandatory **Assign Manager** selector.

Do not add team, department, sub-team, hierarchy or other organizational selectors to the create form. Keep the existing account details/password workflow.

Support account roles should reuse the existing WordPress/plugin role and capability model:
- Administrator remains the site administrator.
- Support Manager is a support staff account with explicitly granted manager capabilities.
- Support Agent is the normal staff account.
- Any existing senior/lead role may be mapped only after auditing actual role definitions; do not invent duplicate staff roles.

Allow administrators to create a manager or promote an existing support agent without making a duplicate account. Role changes and permission configuration belong in the role/directory/team-management views, not as extra create-form fields.

Every active support agent must always have one valid manager. If no support manager exists, use an administrator as the default manager without creating a second account or reducing administrator privileges.

## 4. Agent Directory

Build a searchable, filterable directory with a real detail/profile view. Each row/card must show:

- Avatar, full name, email and role.
- Online/offline/busy availability.
- Assigned manager/team.
- HelpCenter access and HCK access.
- HelpCenter current workload, capacity and pending/follow-up count.
- HCK current workload, capacity and pending count.
- Separate HelpCenter and HCK queue-participation status.
- Current assignment summary and recent activity.

Filters: role, manager, availability, HelpCenter access, HCK access, HelpCenter queue participation, HCK queue participation, and workload state. Add sorting for name, availability, and each product's workload.

Agent actions: view profile, edit account details, change role, change manager, set availability where permitted, set product access, adjust the product-specific capacity, send password reset, force logout, exclude/reinclude from each queue, and safely remove account.

Provide bulk actions for queue exclusion/reinclusion and manager/team transfer. Bulk removal must keep the existing safeguards and must never silently delete ticket/chat history or transfer existing work.

Manual assignment and reassignment tools must be explicit, permission-checked, capacity-aware, and product-specific. Preserve follow-up ownership by default. Any authorized override must show a warning and be audited. Automatic assignment must never choose an unavailable, ineligible, over-capacity or queue-excluded staff member.

## 5. Teams & Management

This is a view inside Support Agent, not a separate top-level section.

Provide a manager directory and proper team-management view. Each manager profile includes:
- Manager identity, role and permitted capabilities.
- Team roster and agent count.
- Team availability and queue-participation state.
- Separate HelpCenter and HCK workload, capacity, pending work and unassigned-work indicators.
- Team activity and performance summaries.
- Team-targeted announcements.
- Manager audit history.

Administrators can create manager accounts, promote existing agents, edit manager details/permissions, assign or transfer agents, bulk-transfer a team, demote a manager, and remove a manager. Manager deletion/demotion must atomically move every direct report to a selected replacement manager before the role/account changes. If the final support manager leaves, an administrator becomes the fallback manager. No agent may be left without a valid manager.

Managers may manage only their own team and only within explicitly granted capabilities. Managers must not see or modify another manager's private team data. Agents must not change their own manager or see another team's private controls.

Agent portal: show a **My Manager** card with manager details. Manager portal: show a real **My Team** view with permitted roster/workload information and manager actions—not just a static list.

Include manager-only private coaching/training notes per agent, visible only to the relevant manager and authorized administrators. Provide a private team communication/instructions area with access controls.

## 6. Queue participation

Queue participation is separate from availability. Changing availability must never silently change queue membership, and queue exclusion must survive logout/login and availability changes.

Keep product controls independent:
- HelpCenter live-chat assignment queue.
- HCK Ticket automatic-assignment queue.

Support permanent exclusion and temporary exclusion with a future expiry, reason, actor and audit history. Excluded staff may continue work already assigned to them. They are skipped for new automatic assignment. Manual assignment should respect exclusion by default; only a specifically authorized override may bypass it, with a warning and audit event. Bulk exclusion/reinclusion must be supported.

At expiry, automatically restore queue participation and dispatch waiting work for that product. If a queue-state read fails, fail closed; never treat a database error as permission to assign.

## 7. Announcements

Build an announcement manager with create, edit, publish, schedule and archive workflows.

Fields: title, message, priority (normal/information, important, urgent), audience, optional link, publication time and expiry.

Audience targets:
- All support staff.
- Selected roles.
- Selected managers/teams.
- Selected individual staff.

Managers may publish to their own team only when authorized. They cannot target other teams.

Track per-recipient read receipts and show unread/read counts. Agents see announcements relevant to them and an unread indicator. Preserve announcement history and audit author/edit/publish/archive actions.

## 8. Bug Reports

Provide a complete issue-reporting and triage workflow.

Agent submission includes:
- Title and detailed description.
- Product: HelpCenter, HCK Ticket or Support Operations.
- Category and priority.
- Expected behaviour and actual behaviour.
- Reproduction steps.
- Optional ticket/reference.
- Secure screenshot/file attachment.

Agents can view and track their own reports, status and authorized replies. They must not see internal notes.

Admin/authorized manager queue includes report ID, reporter, product, priority, status, assignee and timestamps. Actions: assign/reassign, change priority, move through new/in-review/waiting-for-agent/resolved, request more information, reply to reporter, add internal note, resolve and reopen. Internal notes remain private. Attachment validation, authorization and private storage are mandatory.

## 9. Security, data and compatibility constraints

- Reuse existing agent identity, authentication, availability, assignment and product access services. Do not create a second staff-account system.
- Reuse the existing HelpCenter and HCK Ticket capacity functions separately.
- Database migrations must be additive, idempotent and safe on existing installations.
- Preserve all existing agent accounts, roles, permissions, assignments, follow-ups, conversations, private notes, announcements and bug reports.
- Manager transfers must not reassign existing tickets/chats unless a separate, explicitly confirmed assignment action is performed.
- Every AJAX/server operation must enforce capability checks, nonce, ownership scope, validation and audit as appropriate.
- Manager data must be tenant/team scoped at the query layer, not merely hidden in the UI.
- Do not touch unrelated CSS, HTML, Support Operations screens or customer-facing flows.

## 10. Acceptance tests

The release is not complete until automated tests cover behavior, not just source-string presence:

1. Existing agents can log in and retain their current roles, assignments and product access after migration.
2. New agent creation fails without a valid manager and succeeds with exactly one valid manager.
3. Promotion/demotion and manager deletion/transfer cannot orphan a team and do not duplicate accounts.
4. A manager can manage only their own team and only permitted controls; another team's private data is inaccessible server-side.
5. Queue exclusion persists across logout/login and availability changes; HelpCenter and HCK controls are independent.
6. Excluded staff are skipped by every automatic assignment path and cannot self-claim where applicable; authorized manual override is audited.
7. Timed exclusions expire correctly, including concurrent admin changes, and trigger the correct product dispatcher.
8. Existing assigned chats/tickets/follow-ups remain with their owners through manager changes and queue exclusion.
9. Announcements target only intended staff and read receipts are scoped per recipient.
10. Bug-report attachments, replies, internal notes, assignment and status transitions enforce privacy and permissions.
11. HelpCenter and HCK capacities, analytics and workload remain separate.
12. Desktop/mobile workspace navigation renders only the selected view and never flashes the Overview before a selected page.
13. Existing realtime, notifications, private notes, follow-ups and customer workflows continue to pass regression tests.

A passing syntax or source-contract test alone is not proof of completion. Test results and any unverified live-environment behavior must be reported honestly.
