# The v3 look in the web app

On 2026-11-12 the owner decided that the signed-in web app takes the "landing
v3" look, the same one the iPhone app is in: a milk ground, six flat pastels
with ink text, a black LED display as the signature, pixel icons and pastel
goal rows. No gradients and no shadows on content.

This note says what is in that look on the web and what is not yet. The
closest reference is the iPhone brief, `holdmylemonade-ios/docs/design-v3.md`
(tokens, colour meanings, parts, motion). The mockups are the `V3Web*`
artboards of the design canvas; their generator is `tmp/v3-mockups/`.

Rules that hold everywhere: no new functionality, nothing already there gets
lost, no long dashes, every text in lt, en and de.

## Release

Decided by the owner on 2026-11-13: the v3 look goes live everywhere at once
(the web and both native apps). Until then this work stays on its branch: no
merge into what gets deployed and no production deploy, however finished a
part looks.

The same day the owner accepted the top menu as built on the dashboards
(the pill bar with pixel icons and the avatar menu). It is the menu for the
rest of the signed-in pages when they take the look.

## In the v3 look (since 2026-11-13)

**The foundation**

| What | Where |
| --- | --- |
| Colour tokens, light and dark | `resources/css/v3.css` (CSS variables), `tailwind.config.js` (`v3-*` colours: `bg-v3-ground`, `text-v3-muted`, `bg-v3-mint` and so on) |
| Type | Google Sans Flex, self-hosted (see "The typeface"); `--v3-font-display`, `--v3-font-text` in `v3.css`; `font-v3-display`, `font-v3-text` in Tailwind |
| Parts as CSS classes | `v3.css`: `v3-card`, `v3-tile`, `v3-block`, `v3-hero`, `v3-btn` (`-ink`, `-line`, `-soft`), `v3-pill`, `v3-li`, `v3-eyebrow`, `v3-h1` to `v3-h3` |
| Pixel maps, LED digit font, kid colours | `resources/js/utils/pixelArt.js` (ported from `v3kit.py`, tested in `tests/js/pixel-art.test.mjs`) |
| `PixelIcon` | `resources/js/Components/V3/PixelIcon.vue`: the 12 x 12 icons in one colour, drawn without smoothing |
| `LedDisplay` | `Components/V3/LedDisplay.vue`: 16 x 16 dots; Lemo, an icon or a number; a new picture steps in column by column at 22 ms a column, and is simply there under `prefers-reduced-motion` |
| `StreakFlame` | `Components/V3/StreakFlame.vue`: lit is the red flame flickering between two frames (still under reduced motion), waiting is one grey flame |
| `PastelGoalRow`, `PastelCheckbox` | `Components/V3/`: the whole row is the button |
| `PixelProgress` | `Components/V3/PixelProgress.vue`: ten square segments, or one a thing when few |
| `V3Avatar` | `Components/V3/V3Avatar.vue`: the photo, or the initial on the person's pastel |
| The existing Lemo mark | `Components/LemoIcon.vue`, unchanged |

Tokens:

| Token | Light | Dark |
| --- | --- | --- |
| ground | `#FBF8F1` | `#101010` |
| card | `#FFFFFF` | `#1A1A1A` |
| line | `#ECE6D8` | `#262626` |
| text | `#151515` | `#F4F1EA` |
| muted | `#5F5B52` | `#A9A59B` |
| button / on button | ink / milk | `#F4F1EA` / `#101010` |

Pastels are the same in both themes and always carry ink: lemon `#FFE58F`
(Lemo, and whatever needs the parent), mint `#BFEBD2` (done), sky `#C4DCFF`
(waiting), berry `#FFCCD9` (rewards), peach `#FFD5B8` (the streak), lilac
`#DCD2FF` (badges and challenges). A pastel surface (`v3-pastel`) turns the
text and the buttons on it to ink; a card on it (`v3-card`) turns them back
to the theme.

A kid's colour is given, not picked: by place in the family, oldest account
first (mint, sky, berry, peach, lilac, lemon, then round again). A grown-up is
lemon. `composables/useKidTones.js` hands the colour to any part of a page.

**The pages**

Both dashboards (`/app`, `resources/js/Pages/Dashboard.vue` and
`Components/Dashboard/`), rebuilt after `V3WebKid` and `V3WebParent`:

- The kid: the balance on the kid's own pastel next to the LED display (it
  shows "+N" for a moment when a goal is done), today's goals as pastel rows,
  the streak on peach, the saving goal on berry, the week, the badges, the
  family and the activity.
- The parents: a date, a greeting and "New goal"; the lemon "Needs you" block
  with the count on the LED display and both answers as buttons; today as a
  card a kid with a tick a goal; the kids' tiles; the adults; the activity
  with "Praise".
- Everything else the page had is still there in the same look: starter
  packs, the Premium offer, the weekly insight, the next good step, the
  "comeback" and "near reward" moments, the family start card, reminders, the
  offline notice, the referral card.

Since 2026-11-14 every other signed-in page is in the look too, after the
`V3Web*` artboards where one exists and after the system where none does:

- Goals: the kid's (`Pages/Goals/KidIndex.vue`, a pastel row a goal whose
  colour says its state) and the parents' (`Goals/ParentIndex.vue`, kid chips,
  the lemon "Needs you" block, rows a kid with one visible action and a row
  menu).
- Rewards: the kid's shop (`Awards/ChildIndex.vue`, the balance chip, the
  saving goal on berry next to the LED gift, what the balance covers and what
  still needs saving) and the parents' (`Awards/ParentIndex.vue`, "Needs you",
  the shop as cards, history with pills).
- Family (`Family/Index.vue`, every kid on their own pastel), adults, the old
  children page, challenges (lilac, the LED crown), insights (the chart in the
  kids' pastels), the kid's achievements (the month as squares), the FAQ,
  settings and profile, Premium, routines, repeating rewards, the weekly
  planner, onboarding.
- Dialogs: new goal, templates, idea browsers, a wish, give or take Lemo, the
  reason for a rejection, "What's new", a starter pack's contents, deleting the
  account. `Components/Modal.vue` takes `look="v3"`.
- The shell: the footer, flash messages, toasts (`utils/toast.js` picks the
  v3 pill on a v3 page), the account switching screen, the demo banner.
- Since 2026-11-14 also the sign-in pages (sign in, sign up, forgot and
  reset password, confirm password, verify email): `GuestLayout` takes
  `look="v3"` (milk ground, LT, EN and DE as one pill, the v3 footer).
- The cookie notice (`look="v3"` wherever the layout is in the look), the app download prompt (the LED Lemo on mint) and the app
  review prompt (the LED star).
- The celebration after a goal: on a v3 page the confetti is flat square
  pixels in the pastels (gold ones for a badge or the daily momentum) and
  stays off under prefers-reduced-motion; the daily momentum ("Unstoppable")
  is a card with the LED crown at the bottom instead of the Lottie fireworks.

The top menu: the logo, a pill bar with pixel icons (ink for the current page)
and the avatar on the person's pastel, which opens the account menu (language,
switching accounts, settings, Premium, sign out). The owner accepted it as
built on 2026-11-13. `AppLayout` takes `look="v3"` for it; every signed-in page
asks for it now. A kid's place in the family comes with the shared props
(`auth.user.family_place`), so the menu knows the kid's colour on every page.

Parts the pages share, added on the way: `V3PageHeader` (counts, title, one
action), `V3Segmented` (tabs and filters as one pill), `EmptyState look="v3"`,
and in `v3.css` the page frame (`v3-page`, `v3-cols`), fields (`v3-input`,
`v3-field`), choices (`v3-choice`), dialogs (`v3-dialog`), row menus
(`v3-rowmenu`), the balance chip (`v3-balance`) and the toast.

## Differences from the artboards

- The menu has every entry the old one had (My achievements, Family
  challenges, FAQ), not only the five drawn. Under 1100 px it takes a line of
  its own and scrolls sideways.
- Under 1100 px the header scrolls away with the page in a browser. Inside the
  store apps (the v1 WebView, `isNativeApp()`) the menu row stays in view: the
  header sticks with its logo row tucked above the top edge (decided by the
  owner on 2026-11-14).
- "+40 this week" under the kid's balance is not shown: there is no such
  number. The weekly TOP place stands next to the greeting instead.
- Streak badges and achievements carry no emoji: a crown when earned, a lock
  when not.
- The activity list has no icon a type and no colour a type any more: the
  avatar on the person's pastel says who.
- The three sentences under a pending goal or reward ("One approval and the
  goal goes to active" and the like) are gone; the row says what it is and
  who asked.
- "New goal" next to the parents' greeting opens the existing goal form
  (`/family-goals?create=1`).

More differences, from the pages after the dashboards:

- No new actions where an artboard draws one the app does not have: a pending
  goal has no "Reject", a routine has no on/off switch in its row (it is in
  the edit form, as before), the planner keeps its own controls.
- The short sentences under page titles and on cards ("Ready for your
  approval.", "Choose one goal you can really finish soon..." and the like)
  are gone; the page says it with its layout.
- The kid's shop keeps the title "Awards", since "Shop" is already a tab's name.

Since 2026-11-14 the public pages too, each with its structure kept:

- The landing page (`Pages/Welcome.vue`): the same sections in the same order. Redone on 2026-11-14 after the owner found it plainer than the app: headings at the landing's own larger size, left-aligned; the hero's picture is a live piece of the kid's Today (`Components/Home/HeroProductMoment.vue`: the mint block with the LED and the balance, two goal rows, the reward on berry; the first goal ticks itself, the visitor can tick the other) in place of the old app recording; the journey as a chat in mint (kid) and lemon (parent) next to an LED that shows the newest message's picture; the benefits as six pastel tiles; the samples share one balance on a lemon block with the LED (Done adds, Redeem spends, a reward the balance cannot cover is off). The campaign page (`Marketing/MetaCampaign.vue`) is still in the first v3 version.
- Articles (list and article), both SMART goal tools, the guide pages, the legal pages, contact, about. Shared parts for them are in `Components/V3/Public/` (page frame, hero, section, rows, FAQ, the lemon call to action, related links). FAQ answers on those pages are now an accordion with the first one open.
- `GuestLayout look="v3"` is now on every public page: LT, EN and DE as one pill, the demo, sign in and sign up buttons, a menu sheet on a phone.
- No emoji in the interface texts any more (lt, en, de), the sample rewards included. One placeholder keeps its emoji on purpose: the reward wish field asks for one.

Motion, after the iPhone brief:

- Lemo, the crown and the gift on the LED display hop one dot up and back about every 3.6 s at rest.
- A tick: the check draws itself in pixel by pixel (18 ms each); a pastel goal row squashes, overshoots and settles in 0.38 s.
- Both stand still under prefers-reduced-motion.

## Not in the v3 look yet

- Two pages no route leads to (`Pages/Rewards/Index.vue`,
  `Pages/Redemptions/Index.vue`), left as they were.
- The old app recordings (`public/videos/home-app-flow-*`, `Components/Home/HeroAppVideo.vue`) are no longer on the landing page; the files stay.
- The settings page shows the raw role ("parent"), as it did before.

## The typeface

Decided by the owner on 2026-11-12: the web uses Google Sans Flex with its
roundness axis (`ROND`) at 100 for headings and numbers, and at 0 for text.
Bricolage Grotesque was dropped.

On 2026-11-13 the owner chose to serve it from our own host:

- The file: `resources/fonts/google-sans-flex/GoogleSansFlex-latin.woff2`,
  about 156 KB, with the SIL Open Font License next to it (`OFL.txt`).
- It is cut from the full font (3.9 MB, in the Android repo) by
  `scripts/cut-google-sans-flex.py`: Latin with the lt and de letters,
  upright, normal width, weights 400 to 800, with the roundness and the
  optical size axes kept.
- One `@font-face` in `resources/css/v3.css` with `font-display: swap`. Vite
  gives the file a hashed name in `public/build/assets/`, so it is cached like
  the other built files.
- No request leaves the site and the content security policy
  (`font-src 'self' data:`) is unchanged. A browser fetches the file only on a
  page that uses the family, so pages that are not in the v3 look do not.

If the file ever has to be smaller: variant B of the script drops the optical
size axis and comes to about 55 KB. Big headings are then drawn a little
wider; nothing else changes.

Not done: a `preload` for the font. With `swap` the first visit shows the
system face for a moment before the font arrives.
