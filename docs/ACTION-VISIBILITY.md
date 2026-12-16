# Action visibility and route checks

Render a link, button or form only when the current user can use that exact
action on that record in its current state. A page being readable does not
imply that every user can edit, approve, forward or delete its records.

- Reuse the server-side permission and scope checks in the view. Check the
  effective role, ownership, department, workflow state and any prerequisite.
- Use the matching named route and HTTP method. Do not link to an unavailable
  attachment, or to a private related record just because its ID is known.
- Keep the server-side checks. A manually entered URL, a stale page or a
  changed permission can still be denied; hiding controls is not enforcement.
- Cover an allowed and a denied user with populated record fixtures. The role
  navigation test checks local links and verifies form methods and access
  middleware without performing writes. Controller-level rules still need
  focused tests for their record and state conditions.
