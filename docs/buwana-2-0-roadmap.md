# Buwana 2.0 roadmap

Updated December 30th, 2026

This is the plan for moving from Buwana 1.0, the PHP system in this repository, to **Buwana 2.0**: a new login server, in a [new repository](https://github.com/gea-ecobricks/Buwana-org), at a new address, `buwana.org`.

It is written for the development team. It covers what we are building, the order we will build it in, what happens to this repository, and what we still need to decide.

**Contents**

1. [The short version](#1-the-short-version)
2. [Where we are now](#2-where-we-are-now)
3. [Where we are going](#3-where-we-are-going)
4. [What happens to this repository](#4-what-happens-to-this-repository)
5. [The phases](#5-the-phases)
6. [Design reference](#6-design-reference)
7. [Moving an app](#7-moving-an-app)
8. [Risks](#8-risks)
9. [Decisions we still need](#9-decisions-we-still-need)
10. [After 2.0](#10-after-20)

## 1. The short version

**2.0 proves who you are. 3.0 will show where you belong and what you care for.**

| | Buwana 1.0 | Buwana 2.0 |
| --- | --- | --- |
| Repository | This one, `gea-ecobricks/Buwana` | [`gea-ecobricks/Buwana-org`](https://github.com/gea-ecobricks/Buwana-org) |
| Address | `buwana.ecobricks.org` | `buwana.org`. The domain is ours, but nothing runs there yet |
| Language | PHP | TypeScript on Node.js |
| Login protocol | Written by hand | A maintained OpenID Connect library |
| Status | Live, serving all our apps | Phase 0 has begun |

How we will do it:

- **Build beside, not on top.** 2.0 is a fresh codebase. 1.0 stays online the whole time.
- **Share the accounts.** Both servers use the same accounts, so nobody signs up again.
- **Move one app at a time.** Bearthen goes first and GoBrik last. Any app can switch back.
- **Retire 1.0 last,** once every app has moved.

There are no dates here yet. Each phase ends when its "done when" list is met. Estimates and owners should come from the team, once the Phase 0 decisions are made.

## 2. Where we are now

Buwana 1.0 began in March 2025 as a copy of GoBrik's account pages and launched that June. It gives our apps one shared account without a corporate login. It works, and it proved the idea.

It has also shown us its limits:

- **The login protocol is written by hand** in [`authorize.php`](../authorize.php) and [`token.php`](../token.php). This is where mistakes are most costly.
- **It grew out of another app.** Old copies of pages and unused scripts all have to be kept safe.
- **Tokens can't be cancelled,** and there are no refresh tokens, which phone apps need to stay logged in.
- **Tokens are signed with RSA,** which future quantum computers are expected to break.
- **Watersheds are plain text.** Two neighbours can end up with different spellings of the same place.
- **There is no way to know who is real.** Nothing shows whether anyone has met the person behind an account.
- **The app manager is basic.** App settings are long forms where every field is required and images are pasted as web addresses.
- **Some apps are tied to its database,** not just its login. See [GoBrik](#gobrik).

Fixing these inside 1.0 would mean replacing most of it while every app depends on it. A separate 2.0 is safer.

## 3. Where we are going

```mermaid
flowchart TB
    subgraph apps[Apps]
        new["On 2.0<br/>Bearthen first"]
        old["Still on 1.0<br/>AirBuddy, HopeTurtles, Turtle Wrangler, EarthCal, GoBrik"]
    end
    b2["Buwana 2.0<br/>buwana.org<br/>TypeScript on Node.js"]
    b1["Buwana 1.0<br/>buwana.ecobricks.org<br/>PHP"]
    db2[("2.0 database<br/>Sessions, tokens, app settings,<br/>watersheds, IDauth, guests,<br/>profile items, app events")]
    db1[("1.0 database<br/>Accounts, passwords, app connections<br/>until 1.0 retires")]
    old -->|one app at a time| new
    new --> b2
    old --> b1
    b2 --> db2
    b2 -->|private accounts API| b1
    b1 --> db1
```

What people will notice:

- The same email, password and account, with familiar sign-up and login screens
- A watershed chosen from a map
- "Continue as guest" in apps that offer it
- A check beside the name of anyone who has been confirmed in person
- Control over who sees each part of their profile, and a way to download or delete everything

What developers will notice:

- A standard OpenID Connect server that works with ordinary client libraries
- Refresh tokens, and access that can be cancelled
- A new app manager with a test mode, a test login and a history of changes

### Technology

| Part | Choice | Why |
| --- | --- | --- |
| Language | TypeScript | Catches many mistakes before code runs |
| Runtime | Node.js 26 LTS | [Supported until April 2029](https://github.com/nodejs/Release). Bearthen, AirBuddy and HopeTurtles already run on Node |
| Web framework | Express 5 | Already used in our Node apps |
| Login protocol | [oidc-provider](https://github.com/panva/node-oidc-provider) | A maintained OpenID Connect library |
| Pages | EJS templates with 1.0's styles | Keeps the current look |
| Database | MySQL 8.4 LTS | Close to what we run now, with the map lookups watersheds need |
| Server | Its own small VPS: Ubuntu LTS, nginx, systemd | A break-in on another site can't reach everyone's logins |

## 4. What happens to this repository

This repository stays the home of 1.0 until the last app has moved. Then it is archived.

**From now on, 1.0 gets:**

- security and bug fixes
- the small bridge changes listed below
- nothing else. New features go into 2.0

**Bridge changes to make here**

- [x] A small private accounts API, [`api/buwana2_accounts.php`](../api/buwana2_accounts.php), that only 2.0's server can call. It replaces the encrypted database link we first planned
- [x] Deploy it, with its settings file `accounts_api_env.php` on the server. Live and checked on December 30th, 2026
- [ ] Limit it to 2.0's address: fill in `$accounts_api_ips` in that file. This waits for the new server, which has no address yet. First check that `REMOTE_ADDR` on 1.0's host holds the caller's real address
- [ ] A new `idauth` column in `users_tb`, sent to apps by [`token.php`](../token.php) and [`userinfo.php`](../userinfo.php)
- [ ] A notice in the README pointing to the new repository

**What moves, and what doesn't**

| In 1.0 | In 2.0 |
| --- | --- |
| Accounts, passwords and app connections | Kept. Shared first, then moved at the end |
| Look, logos and icons | Reused |
| Wording and translations in seven languages | Reused and checked, page by page |
| Permission names, such as `buwana:profile` | Kept, so apps change as little as possible |
| [Light and dark mode rules](color-mode-policy.md) | Kept |
| `authorize.php`, `token.php`, `userinfo.php` | Replaced by the library |
| Sign-up, login and app-connect pages | Rebuilt with the same steps |
| App manager | Rebuilt and redesigned |
| Writing new users straight into an app's database | Dropped. Each app creates its own record at a person's first login |
| Old page versions, such as `login-old.php` | Left behind |
| Support chat in `cs_system/` | To decide. See [section 9](#9-decisions-we-still-need) |

## 5. The phases

```mermaid
flowchart LR
    p0[0. Foundations] --> p1[1. Core login]
    p1 --> p2[2. Sign-up<br/>and places]
    p1 --> p3[3. App manager,<br/>first stage]
    p2 --> p4[4. Bearthen<br/>moves]
    p3 --> p4
    p4 --> p5[5. IDauth<br/>and app events]
    p5 --> p6[6. The other<br/>apps move]
    p6 --> p7[7. Retire 1.0]
```

Phases 2 and 3 can run side by side. Everything else depends on the phase before it.

### Phase 0: Foundations

**Goal:** a repository, a server and an address, with the big decisions made.

- [ ] Make the decisions marked "before Phase 1" in [section 9](#9-decisions-we-still-need)
- [x] Create the new repository, with the README, architecture document and licence files
- [ ] Protect the main branch: changes need a review and passing tests
- [ ] Turn on secret scanning. No key, password or token ever goes into Git
- [ ] Set up automatic checks: types, tests, code style and dependency alerts
- [ ] Set up the server, with a separate test copy that has its own database and made-up accounts
- [ ] Point `buwana.org` at the server, with HTTPS. Protect the domain account with two-step login, a registrar lock and automatic renewal
- [ ] Prove that the server can reach 1.0's accounts through the private accounts API
- [ ] Set up nightly backups, and restore one to prove they work
- [ ] Bring 1.0's security up to date, including fresh signing keys and app secrets
- [ ] Agree on a private place to report and track security problems

**Done when:** a "hello" page runs at `https://buwana.org`, a merged change reaches the test copy automatically, and the test copy can read a made-up account through the accounts API.

### Phase 1: Core login

**Goal:** a test app can log someone in through 2.0 with an existing account.

- [ ] Set up oidc-provider with our settings and database
- [ ] Read accounts from 1.0's database and check the existing password hashes
- [ ] Build login, logout, email codes and password reset
- [ ] Issue the three kinds of token, with refresh and cancellation
- [ ] Set up signing keys in protected files, with scheduled replacement
- [ ] Send the same `sub` and `buwana_id` as 1.0 for every existing account
- [ ] Include `idauth` in every login from the first day, as `none`
- [ ] Limit repeated attempts, and record security events without personal details
- [ ] Run the [OpenID conformance tests](https://openid.net/certification/)

**Done when:** a trial copy of Bearthen logs in through 2.0, stays logged in past 90 minutes, and logs out. The conformance tests pass, and a comparison of test accounts shows identical IDs on 1.0 and 2.0.

### Phase 2: Sign-up and places

**Goal:** a new person can create an account on 2.0.

- [ ] Rebuild the sign-up and app-connect screens
- [ ] Import the river basin shapes, and build the watershed step with its map
- [ ] Give watersheds and communities permanent IDs
- [ ] Write each confirmed watershed name back to 1.0's `location_watershed`
- [ ] Store profile items with visibility settings
- [ ] Build download and delete, including telling connected apps about a deletion
- [ ] Record each consent separately: privacy terms, optional cookies, newsletter
- [ ] Bring across all seven languages, and test the pages on phones, with a keyboard and with a screen reader

**Done when:** a person who signs up on 2.0 can also log in to an app that is still on 1.0, and can download and delete their data.

### Phase 3: App manager, first stage

**Goal:** apps can be set up and run safely on 2.0.

- [ ] Build the Login, Permissions, Team and Activity sections
- [ ] Add test and live modes, with automatic checks before an app goes live
- [ ] Let GEA admins turn off a misused app
- [ ] Add the Approved Buwana App review, with its green check mark
- [ ] Add the test login
- [ ] Bring across each app's settings from 1.0, with new keys and secrets

**Done when:** a team member can register a test app and log in to it without help, and Bearthen's settings are managed there.

### Phase 4: Bearthen moves

**Goal:** the first real app runs on 2.0.

- [ ] Move the website, `b.earthen.io`
- [ ] Release a phone app version that uses 2.0, with Bearthen's server accepting both 1.0 and 2.0 logins until old versions are gone
- [ ] Add "Continue as guest", if there is something useful for guests to do
- [ ] Watch for two weeks: failed logins, errors, speed and support messages

**Done when:** existing users keep their books and settings, new users can sign up, the phone app stays logged in, and we have practised switching back to 1.0.

Bearthen goes first because it is new, lightly used and already on Node. Its server also accepts random access tokens already, and finds its users by `sub`.

### Phase 5: IDauth and app events

**Goal:** people can be confirmed in person, and apps can share what people do.

- [ ] Build the confirmation screens with their one-time QR codes, and the admin screens
- [ ] Set the first admins directly on the server
- [ ] Require a second login step for Full and Admin holders
- [ ] Show checks in Bearthen, then add `idauth` to 1.0 for the other apps
- [ ] Open app events, with GoBrik as a likely first sender

**Done when:** a check given in person appears in Bearthen and in one app still on 1.0, and disappears from Bearthen within about an hour of being revoked.

### Phase 6: The other apps move

**Goal:** every app uses 2.0.

- [ ] Finish the app manager: Look and feel, People, and the setup guide
- [ ] Move AirBuddy
- [ ] Move HopeTurtles and Turtle Wrangler
- [ ] Move EarthCal
- [ ] Move GoBrik

Each app follows the checklist in [section 7](#7-moving-an-app).

**Done when:** no app has used 1.0 for a month.

### Phase 7: Retire 1.0

- [ ] Move accounts into 2.0's database, after practising on a copy
- [ ] Move passwords to stronger hashing (Argon2id) as people log in
- [ ] Redirect old `buwana.ecobricks.org` links
- [ ] Keep a final encrypted backup for an agreed time
- [ ] Switch off 1.0 and archive this repository

**Done when:** 1.0 is off and nobody notices.

## 6. Design reference

### Accounts

Until 1.0 retires, its database is the only home for accounts. Copying them would let passwords and profiles drift apart.

- **`sub`** must be exactly what 1.0 sends today: the person's `open_id`, or `buwana_<id>` if they have none.
- **`buwana_id`** must also be sent. GoBrik, EarthCal, AirBuddy and HopeTurtles all use it.
- **Sessions** are separate, so someone using apps on both servers may log in twice during the move.
- **Login codes and reset links** are stored only as hashes, work once, and last 10 minutes.

### Tokens

| Token | 1.0 | 2.0 |
| --- | --- | --- |
| ID token (who logged in) | RSA-signed, 90 minutes | Signed, 10 minutes, checked once at login |
| Access token (calls an API) | RSA-signed, 90 minutes, can't be cancelled | Random string, 30 minutes, can be cancelled |
| Refresh token (stays logged in) | None | Random string, replaced at each use, ends after 60 days unused |

A random token has no signature to break, so only the ID token needs protecting from quantum computers:

- **ML-DSA-65** ([RFC 9964](https://www.rfc-editor.org/rfc/rfc9964.html)) for apps that support it. These tokens are about 4.5 KB, so apps keep them on the server and never in a cookie.
- **ES256** for apps that can't yet. It is widely supported, but not quantum-safe.
- **No RSA.** The signing method is a setting for each app.

### Guests

A guest gives a name and an email and can use an app's basic features straight away. GoBrik already does this for course sign-ups.

| Buwana handles | Each app decides |
| --- | --- |
| The form, email confirmation and spam limits | Whether to accept guests at all |
| One guest ID, the same in every app | What guests can do |
| Turning a guest into a full account | Any extra questions |
| Deleting unused guests | Asking about its own cookies |

- Apps receive `account_type`, which is `guest` or `member`.
- A guest's `sub` is a long random ID. It is saved as `open_id` when they sign up, so it never changes and nothing is lost.
- **Guests have no `buwana_id`.** An app that finds its users by that number must switch to `sub` before it accepts guests.
- Until the email is confirmed, apps shouldn't let a guest publish or message others.
- The form gives the same reply whether or not an email already has an account.

### Watersheds

- Shapes come from [HydroBASINS](https://data.hydrosheds.org/file/technical-documentation/HydroBASINS_TechDoc_v1c.pdf), a free worldwide map of nested river basins that requires attribution. It has no names, so these come from OpenStreetMap and then from local communities.
- A person enters their area, sees the watershed that contains it, and confirms it, picks a neighbour, or chooses "I don't know".
- Basins and watersheds are stored separately, so a community can merge or rename its watershed without changing the map.
- Existing users are shown a suggestion at their next login. Their original river name is never overwritten by a guess.
- Apps receive the watershed's ID and name. Exact coordinates need a separate permission.

### IDauth

A check means one thing: **a trusted member met this person in real life and confirmed they are who they say they are.** We store no identity documents.

| Level | Sent as | Shown as | Can do |
| --- | --- | --- | --- |
| No IDauth | `none` | Nothing | Use Buwana and its apps as normal |
| Basic | `basic` | Light green check | The same, with the check |
| Full | `full` | Dark green check | Give Basic to people they meet |
| Admin | `admin` | Ocean blue check | Give, change or revoke any level |

**Confirming someone:** the two people meet. The new member shows a QR code that changes every minute. The Full or Admin holder scans it and confirms they are together and that this is who the person says they are. The new member accepts.

**Rules to build in**

- There is no remote route. Under-18s can be confirmed in person, on their own.
- Nobody can change their own level, and the last admin can't be removed.
- One admin can make another until there are five. After that, two must agree.
- Every check records who gave it, and daily limits stop mass approvals.
- A name change hides the check until it is confirmed again.
- `idauth` goes to every app with every login, whatever its permissions. It gives no special rights inside an app.
- To show checks beside other people's names, an app's server asks Buwana for up to 100 connected people at once.

**In 2.0, admins do most of the confirming.** Full IDauth works but goes to only a few people as a trial. It opens to the community in 3.0.

### App manager

One page per app, with short sections instead of long forms.

| Section | What it holds | Stage |
| --- | --- | --- |
| Overview | Health, sign-ups and what needs fixing | First, in a simple form |
| Identity | Name, slogan, description, links, contact | First, in a simple form |
| Login | Return addresses, client secret, signing method, guests, test login | First |
| Permissions | Each permission in plain words, why the app needs it, and what people will see | First |
| Team | Owner, developer, designer and viewer roles | First |
| Activity | Who changed what, and recent login errors | First |
| Look and feel | Image uploads, with a live light and dark preview | Second |
| People | User numbers, with personal details limited to what the app may see | Second |

**Rules to build in**

- Each section saves separately, checks fields while the person types, and shows what will change before saving.
- Only the fields that login needs are required.
- Sensitive changes ask the person to log in again, and email the app's owners.
- Secrets are shown once and stored as hashes. An old one keeps working for a set time during replacement.
- Signing keys never leave the server and are never shown.
- New apps start in test mode, where only their team can log in.
- **No approval is needed to go live.** An app's owner switches it to live themselves, once automatic checks on its login settings pass.
- **Approved Buwana App.** An owner can ask for a review by a GEA admin. Apps that pass get a green check mark, always shown with the words "Approved Buwana App" so it isn't mistaken for a person's IDauth check. Apps without it work just the same.
- GEA admins can take the approval away, or turn off an app that is misused. Every review decision is recorded.
- Every switch does what it says: turning an app off stops its logins.

### Groundwork for 3.0

These are built in 2.0 because they are hard to add later.

- **Permanent IDs for places.** Never reused. When two places merge, the old ID points to the new one.
- **Visibility for each profile item:** only me, my community, my watershed, or everyone. New items start as "only me".
- **Events from apps,** such as "training completed". The person agrees first, separately for each app, and can see and delete each one. An app can send events before its logins move.
- **Download and delete.** Connected apps are told about a deletion, and the person sees which have confirmed it.

### New tables

| Area | Tables |
| --- | --- |
| Watersheds | `basins_tb`, `watersheds_tb`, `watershed_basins_tb`, `watershed_names_tb`, `watershed_countries_tb`, `user_watersheds_tb` |
| Communities | `community_ids_tb` |
| IDauth | `idauth_tb`, `idauth_events_tb` (only ever added to), `idauth_codes_tb` |
| Guests and consent | `guests_tb`, `consents_tb` |
| Profiles and events | `profile_items_tb`, `app_events_tb`, `data_requests_tb` |

Tables for sessions, tokens and the app manager will be designed in Phases 1 and 3.

## 7. Moving an app

**Checklist for each app**

- [ ] Register it on 2.0, in test mode
- [ ] Change the issuer, key address and signing method. Look for places where these are fixed in the code
- [ ] Check the issuer, audience, expiry and nonce of each login
- [ ] Use refresh tokens where people should stay logged in
- [ ] Replace links to 1.0's pages and APIs
- [ ] Show the `idauth` check, with its text label
- [ ] Decide whether to accept guests
- [ ] Test with an old account, a new account, and one that has used several apps
- [ ] Go live with the old settings ready, then watch for two weeks

**What each app needs**

| Order | App | Runs on | Main work |
| --- | --- | --- | --- |
| 1 | Bearthen | Node, plus a phone app | RSA and the key address are fixed in the code. Its phone app is ready for refresh tokens |
| 2 | AirBuddy | Node | Uses `buwana_id` |
| 3 | HopeTurtles and Turtle Wrangler | Node, plus an Android app | RSA is fixed in the code. The Android app needs a release |
| 4 | EarthCal | PHP and browser, plus desktop apps | Reads some Buwana data directly. Snap and Mac apps need releases |
| 5 | GoBrik | PHP | See below |

### GoBrik

GoBrik is by far the largest piece of work. **About 80 of its files connect straight to Buwana's database,** and about 50 of them run queries on it, instead of asking through an API. That can't continue: in 2.0, the databases are closed to apps.

This can start early, while GoBrik is still on 1.0:

1. List what those files read and write.
2. Sort them into data GoBrik gets at login, data it should store itself, and data it must ask Buwana for.
3. Build the few Buwana APIs that are really needed.
4. Move the files over in small groups.

GoBrik's own guest sign-up keeps working until it moves. Its confirmed guests are then moved into Buwana.

### Switching back

An app switches back by restoring its old settings. This works because accounts are shared and IDs are identical. People will need to log in again, and guests can't log in on 1.0 until they have a full account.

## 8. Risks

| Risk | What we do about it |
| --- | --- |
| The accounts API in 1.0 is misused | Only a server with the key can call it, it answers about one person at a time, and it never sends password hashes. Limit it to 2.0's address once the server exists |
| Someone's ID differs between servers, and they lose their data in an app | Compare IDs for test accounts, then for every account before each move |
| A fault in 2.0 locks everyone out | Move one app at a time, keep the way back ready, and keep the login server small |
| 2.0 depends on 1.0's database during the move | Watch both, and make sure 2.0 shows a clear message if the link fails |
| GoBrik's database use takes longer than expected | Start the list early. It doesn't depend on 2.0 |
| 1.0 needs attention while we build | Keep it to security, bug fixes and bridge changes |
| A stolen Full or Admin account hands out checks | Second login step, daily limits, a full history, and revocation |
| The work depends on one or two people | Reviews on every change, written setup steps, and two people who can deploy and restore |

## 9. Decisions we still need

**Before Phase 1**

- [x] **Permanent address.** `https://buwana.org`. Every token names it, so it can't easily change later
- [x] **Database link.** Not used. 1.0's database doesn't offer encryption, so 2.0 asks 1.0's private accounts API instead
- [x] **Server.** Its own VPS
- [x] **Repository.** [`gea-ecobricks/Buwana-org`](https://github.com/gea-ecobricks/Buwana-org)
- [x] **Licence.** The same as 1.0: GPL v3 for code and CC BY-SA 4.0 for content
- [ ] **People.** Who builds, who reviews, and who can deploy?

**Before Phase 2**

- [ ] **Watershed size.** Which HydroBASINS level feels like home? Try two or three levels on Luzon and in one other region we know well

**Before Phase 3**

- [ ] **Approved Buwana App reviews.** What do admins check, and which later changes need a new review? Recommended: who runs the app, its privacy terms and the permissions it asks for, with a new review when its name, owner, return addresses or permissions change

**Before Phase 4**

- [ ] **What Bearthen guests can do.** Recommended: read and try the app on one device. Syncing needs a full account
- [ ] **How long guests are kept.** Recommended: 7 days if unconfirmed, 3 months if unused

**Before Phase 5**

- [ ] **People admins already know.** QR code in person, or a list? Recommended: the QR code, because it also proves the account is theirs

**Before Phase 6**

- [ ] **Support chat.** 1.0 includes a support chat system. Rebuild it, replace it or drop it? Recommended: keep it out of the login server

## 10. After 2.0

3.0 starts once every app has moved. Its direction, not its design:

- **Deeper profiles:** watershed, community, skills to teach, and what people have done across the apps
- **Community IDauth:** members confirm each other, with guidance
- **Watershed home pages:** the people, communities, projects and events of each watershed
- **Stewardship record:** a shared history of regenerative work, with no scores or leaderboards
- **Community decisions:** confirmed members choose names, projects and Full IDauth nominees
- **Watershed calendar:** local ecological cycles from EarthCal's planned cycle API
- **Secure messaging:** an add-on app, to be designed later

These will run as separate services that use Buwana to log in, so a fault in one never stops people logging in.
