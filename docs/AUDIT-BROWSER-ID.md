# Audit Log browser IDs

The Management-only Audit Log shows a CRM-issued browser ID next to the IP
address on newly recorded browser actions. Apply the new database migration
with `php artisan migrate --force` when releasing this version. It adds a
nullable indexed field without rewriting old records.

The ID is a label derived from a randomly generated, encrypted first-party
cookie issued to signed-in users. It is not an account credential, MAC
address, fingerprint, or proof of a physical device. Separate browser profiles
get different IDs even if they share an IP. An ID persists for up to 180 days
on the same CRM host; clearing cookies or using another profile changes it.
Historical records and events without a browser show “Not recorded”. No
historic identity is inferred from an IP address or from a user agent.
