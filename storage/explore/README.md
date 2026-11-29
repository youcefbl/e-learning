# Browser exploration scripts

Used for the hands-on browser test of 2026-11-29. They drive the running dev stack
with headless Chrome (Node 22: `source ~/.nvm/nvm.sh && nvm use`). Output goes to
`storage/explore/out/` (ignored by git). All three change demo data: reseed afterwards
with `php artisan migrate:fresh --seed`.

- `crawl.mjs [student|teacher|staff|admin|guest]`: opens every screen of a role and clicks
  every safe control, logging JS errors and HTTP errors. `CLICK=0` only renders the
  screens; `LOCALE=ar|fr|en` picks the language. It reloads before every click, so run
  one role at a time (the API limits each account to 240 requests a minute).
- `flows.mjs [teacher|student|staff|guest]`: real tasks in English, such as building a course
  with uploads, scheduling a class, joining a course, chatting, 2FA and password reset.
- `admin.mjs`: every back-office resource: its list, an empty create form, and a record
  saved unchanged. `ACTIONS=0` skips opening the table actions.
