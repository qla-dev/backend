# Company team roles and superadmin access

Implemented 5 November 2026. User explicitly authorized isolated implementation and main publication while the shared board is unavailable, including an exception to its file and git reservation requirement.

`CompanyTeamAccess` resolves team authority from the target company: platform superadmin/master override, company ownership, then an active membership and its `company_role_id`. A company role update never changes `users.role_id`. Ownership cannot be reassigned through team APIs. Platform/account roles and the existing global feature matrix remain separate from company team responsibilities.

Accounting/CRM/OPS actions still require explicit company-scoped `accounting_permissions` abilities. A Finance role, department or Road subdepartment never implicitly grants those abilities. Superadmin/master can list companies and access accounting/OPS without a membership or permission row; owned and actively connected companies sort before the rest. Normal users still see only owned/active companies, and inactive membership blocks accounting access even if an old permission row remains.

Team responsibilities come from `company_user.company_role_id`. The team API rejects manual updates to `departments`, `business_departments` and `subdepartments` and omits them from member responses. Historical values remain in place for migration compatibility. The driver's initial OPS filter is road, the forwarder's is customs and the warehouse operator's is warehouse. Other roles start with all transport modes. The filter has no effect on access.

Team managers can read `GET /company-memberships/licences?company_id=…`. The summary uses the company owner's subscription or the company plan when no subscription exists. Each active user counts once in the selected company, including the owner even without an explicit membership. Pending invitations and inactive memberships use no seats. Available seats are informational. Only the owner can upgrade their own plan through pricing. Platform administrators use the existing subscription editor for the owner.

The additive `2026_11_05_000001_scope_company_team_roles` migration snapshots existing assignable account roles into memberships and maps organization values. It does not create users, seed records, reset databases, touch invoices or grant accounting abilities. `PrepareOpsRelease` includes this finite migration and rejects unregistered partial schema. A rollback must retain membership data rather than dropping its columns. Deployment must use the existing verified database preflight; no generic migrate/seed/reset command is needed.

Until the migration is installed, read paths retain legacy organization compatibility and superadmin access works; team mutations return 503 instead of changing the global user role.

Team list/show/mutation endpoints check company scope. Destruction deactivates a membership and retains its history. Invite creation and user lookup require company team management. Invite acceptance checks the authenticated email, expiry, role, inviter's current authority and existing membership; it assigns the company role only and is idempotent for the already accepted invitation. It never grants accounting permissions. No email is sent by this implementation.

Frontend team management uses the selected workspace and server-provided `membership_role` and `can_manage`. Company switching resets OPS forms and ignores stale overview responses. The module cards show platform access for reference. Company grants are managed separately.

Financial UI consolidation, invoice/payment/POS workflow changes and new closing rules are excluded. See the Qla/Keno review proposal for future phases 2–4; they await review.
