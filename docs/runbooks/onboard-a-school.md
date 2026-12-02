# Runbook: Onboard a school

Prompt 12 (§8.5 Figure 6, §9.9). Needs: one person with `onboarding.manage` (+ `onboarding.contacts_view` to enter contacts), a **different** person with `onboarding.approve`, and someone with `tenant.provision`. The queue worker must be running (`make up` locally; Supervisor in production).

1. **Check the registry.** The county and district exist and are active (Platform → Districts). If not, a holder of `registry.manage` registers them first.
2. **Create the record.** Platform → School onboarding → New onboarding record. Fill every required field: official name, category, county, district, levels, address, estimated enrolment (planning estimate), operating currency, Principal (name + phone or email), first School Administrator (name + email). Photos are optional (JPG/PNG/WebP, 2 MB). Save the draft.
3. **Check the duplicate warning.** If the record page shows "Possible duplicate", confirm it is a different school before continuing.
4. **Send for approval.** On the record page: Send for approval.
5. **Approve (another person).** The approver opens the record, checks it, and chooses Approve (or Reject with a reason).
6. **Set up the school.** A holder of `tenant.provision` chooses Set up the school. The page shows each step. Expect "Set up (some steps open later)": academic structure (Prompt 15) and the SMS allocation (Prompt 18) are recorded as opening later.
7. **If set-up stops.** The page shows the step and a plain reason. Fix the cause (e.g. an inactive plan: choose another plan on the plans screen; "a database named … already exists": an operator inspects it — never delete it without the D-21 workflow), then choose Resume set-up. Finished steps are not repeated.
8. **Check the result.** Platform console → the school (by its new 8-digit code): status Active, database Ready, profile Pending/Unpublished. In development, the invitation is in Mailpit (http://127.0.0.1:8025).
9. **The new administrator** opens the link (72 hours, once), chooses a password, signs in at `/school/login` with the school code and the email, and sets up two-step login. If the link expired before they activated, a server operator runs `php artisan onboarding:reinvite <code> --reason="…"` (audited; a new link replaces the old one; refused once the account is active).

Never type a school code: the registry generates it. Never give the school its database name or credentials.
