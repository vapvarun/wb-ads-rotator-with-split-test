# WB Ad Manager: journey book (QA starts here)

Version 3.2.0, written 6 Dec 2026 after the first-customer walk found major functional and UX gaps that weeks of card-by-card QA had missed. This file replaces "check the cards" as the starting point of every QA cycle. Cards are checked inside these journeys, never on their own.

## How we walk (rules)

1. **Expectation first.** Every step below states what the person expects, in their words. We judge the build against that line, not against what the code does.
2. **Start from nothing.** Each journey starts with a brand-new account: $0 balance, no ads, logged out, on the public page. Seeded accounts with money are never the main walk; they only hide the first-purchase path.
3. **Every pricing type.** One-time package, pay per click and pay per 1,000 views are separate journeys. A fix to one is walked in all three.
4. **Both sides.** Every step that moves money or status is checked on the advertiser's screen, their email, the owner's screen and the owner's email, plus the numbers (My ads, Overview, Analytics, Balance, Revenue must agree).
5. **Real browser, real gateways.** Stripe and PayPal test modes, 1440 and 390, light and dark, Reign and one block theme. Data tools only set up or add evidence.
6. **Promises are tested.** Anything the advertise page, a package card, an email or a notice promises ("pay online", "returned if not approved", "runs 30 days") is a step we prove.
7. **Severity by what the person feels:** Stuck (cannot finish), Worried (money or trust in doubt), Bumpy (finishes, but confused or repeats work), Polish. One Stuck or Worried outranks every Polish card.

## When each journey is walked

| Moment | Walk |
|---|---|
| Start of every QA cycle | J1 to J11, all of them, before any card |
| A card lands in Ready for Testing | The journey(s) the card names, end to end, not just the card's screen |
| A money change (charge, hold, refund, gateway, email) | J2, J3, J4, J5 and J8 |
| Before release | All journeys on a fresh install (Free only, then Free + Pro) and on the upgrade lab |

## Personas

- **Visitor**: reads the site, sees ads, may click.
- **Rosa, new self-serve advertiser**: small business, not technical, $0, pays by card.
- **Returning advertiser**: has run ads before, has a balance or a plan.
- **Managed advertiser**: billed offline by the owner; must never see money.
- **Site owner**: sells ads, approves, watches revenue, runs house ads.
- **Seller and buyer**: classifieds marketplace.
- **Link partner**: asks for a paid or free link.

---

## J1. Owner sets up selling (first hour, fresh site)

| Step | Expectation |
|---|---|
| Activate, wizard | "I know what is on, what is off, and what to do next." |
| Packages | "I can make one package of each kind (one-time, per click, per 1,000 views) and see what the advertiser will see." |
| Payments | "I can turn on Stripe and PayPal test mode and do a test purchase before going live." |
| Advertise page | "I am told the page exists, and how to link it from my menu and from my ad spaces." |
| Emails | "I can see which emails go out, to whom, and send a test." |
| Check | Every promise on the advertise page is true for the packages and payment settings I chose. |

## J2. Rosa buys a one-time package from $0

| Step | Expectation | Must see |
|---|---|---|
| Finds advertising | "There's a way to advertise here." | A link from the menu or an ad space (owner's choice, but J1 told them how) |
| Reads packages | "I know what I get, for how long, where, and the price." | Plain words, no "Widget", no counts like "18 placements" |
| Signs up | "Quick, no password to invent, I know what happens next." | Welcome email; waiting screen talks about ads and her chosen package |
| Approved | "The email takes me straight to the package I chose." | Order opens with that package ticked |
| Builds the ad | "Three steps: what I'm buying, my ad, review and pay. I always see what I'm buying and what it costs." | Step 1: package (with its price type: one price, per click or per 1,000 views), only the places that package includes, dates. Step 2: Image / Ad code / Text tabs, the size check, a live preview. An order box on every step ("$25.00 for 30 days. Held when you send, returned in full if it isn't approved."); no campaign name anywhere; no "Short by" on every card |
| Review and pay | "I see the total, and I can pay it here." | Balance used first: "Send ad, $25.00 from Balance" (covers), "Send and pay $15.00" (partly), "Send and pay $25.00" (none); From your Balance, To pay now, Balance after; the charge is exact to the cent, a shortfall below the $10.00 minimum is raised to it, and what stays in the Balance is said (D1) |
| Sent | "My ad is with the owner; my money is safe." | One email "We received your ad", no "Balance is low" |
| Approved, live | "It's live, where and until when." | Email names the place and end date; status Live everywhere |
| While running | "How is it doing?" | "Paid $25.00. Day 12 of 30. Views, clicks, click rate" on the order's row in My ads, Overview, Analytics; its versions sit under it with no money |
| Ends | "It ended; this is what I got." | "Ended Jan 14. Final cost $25.00. Views, clicks." on screen and email |

## J3. Rosa buys pay per click from $0

Same steps as J2, plus:

| Step | Expectation | Must see |
|---|---|---|
| Package card | "I pay per click, never more than the maximum." | "$0.50 per click, up to 100 clicks. At most $50.00." |
| Review | "I know how much is held and why." | Order box: "$0.50 per click, up to 100 clicks. At most $50.00, held when you send. You pay only for clicks; the rest comes back." (D4); "Send and pay $X" for what the Balance does not cover |
| While running | "How much have I used, how much is left?" | Order row: "Used $12.50 of $50.00. $37.50 still held. 25 of 100 clicks." Clicks counted once, bots ignored |
| Budget used | "It stopped when my money ran out, as promised." | Stops at the limit; email at 80% and at the end |
| Ends early or late | "I got back what wasn't used." | "Ended Jan 14. Final cost $31.00 for 62 clicks. $19.00 returned to your Balance." Balance history shows one return line |

## J4. Rosa buys pay per 1,000 views from $0

As J3, with views: "$4.00 per 1,000 views, up to 10,000 views. At most $40.00, held when you send." While running: "Used $9.60 of $40.00. $30.40 still held. 2,400 of 10,000 views." End: "Ended Jan 14. Final cost $28.00 for 7,000 views. $12.00 returned to your Balance."

## J5. Things that go wrong (walk for J2, J3 and J4)

| Case | Expectation |
|---|---|
| Ad not approved | "My money came back, once, and I know why." Reason shown; Balance and email agree |
| Changes requested | "I know what to fix, and I can resend without paying again." |
| Payment abandoned | "My ad waits for payment; I can pay or delete it." No ghost charge |
| Payment fails | "I'm told plainly; nothing was charged." |
| Paused and resumed | "Pausing stops showing; my money is not used while paused." |
| Budget used early | "It stopped; the rest came back." |
| Owner cancels | "I'm told, and unused money comes back." |
| Two tabs, double clicks | "I was charged once." |
| Adding versions to an order | "I can add a version any time the order runs; it adds no money and goes to review." Versions sit under their order on My ads with the order's dates, and only the order row shows money |

## J6. Returning advertiser

| Step | Expectation |
|---|---|
| Second ad from Balance | "Paid from my Balance, no detour." |
| Top up | "Any amount I need; the receipt says what I paid and my new Balance." |
| Plan: subscribe, switch, cancel | "I see what I pay today, what my Balance will be after, and when it renews or ends." |
| Statement and CSV | "The same words and numbers as the screens." |

## J7. Managed advertiser (billed offline)

Walk J2 to J4 as a managed account (the owner picks Managed on Approve). Expectation: "I see my ads, delivery and results; I never see a price, Balance, Add funds or Short by." Every screen, dialog, email and CSV.

## J8. Site owner, daily

| Step | Expectation |
|---|---|
| New advertiser and new ad | "I'm told, with a link to the right item." |
| Approve, reject, ask for changes | "The confirm box names the ad and the money that moves." |
| Revenue | "Totals match what advertisers paid; corrections and refunds are labelled." The built-in ledger vs revenue check is empty |
| My own ads | "No approval, no charge." |
| Offline payment, manual credit | "Named, with the amount and the new Balance." |
| Delete an order | "Delete never loses the money trail: an order money moved on is cancelled and kept, its money back once; one that never touched money is gone." |

## J9. Classifieds: seller and buyer

| Step | Expectation |
|---|---|
| Seller posts (free and paid upgrades) | "I know the price before I pay; the listing goes live after review." |
| Buyer finds and contacts | "I can message the seller; we both see the conversation." |
| Seller: sold, renew, expire | "I'm told before it expires; renewing shows the price." |

## J10. Link partnership

Visitor asks for a link; owner accepts or declines with a reason; the partner is told and sees the link's status.

## J11. Visitor

Ads show in the places sold, rotate fairly, never break the page at 390; a click opens the right link and counts once; bots are not counted.

---

## Journey files

Each line is one journey file: the repo, its path, and the journeys it walks. `bin/check-journey-book.php` (in both repos) keeps this list, the files, the coverage matrix, CORE_PATHS.md and audit/escapes.json in step. Add a file here in the same change that adds it.

- Pro `audit/journeys/advertiser/01-owner-sets-up-selling.md` J1
- Pro `audit/journeys/advertiser/02-new-advertiser-one-time-from-zero.md` J2
- Pro `audit/journeys/advertiser/03-new-advertiser-per-click-from-zero.md` J3
- Pro `audit/journeys/advertiser/04-new-advertiser-per-view-from-zero.md` J4
- Pro `audit/journeys/advertiser/05-advertiser-unhappy-paths.md` J5
- Pro `audit/journeys/advertiser/06-returning-advertiser.md` J6
- Pro `audit/journeys/advertiser/07-managed-advertiser-no-money.md` J7
- Pro `audit/journeys/advertiser/08-owner-daily-review-and-revenue.md` J8
- Pro `audit/journeys/advertiser/09-classifieds-seller-and-buyer.md` J9
- Free `audit/journeys/customer/10-link-partnership.md` J10
- Free `audit/journeys/customer/11-visitor-sees-and-clicks-ads.md` J11

Single-check regression journeys (run by `composer journeys`; each sits under the book journey named):

- Free `audit/journeys/admin/01-create-publish-ad.md` J1
- Free `audit/journeys/admin/02-admin-surfaces-render-clean.md` J8
- Free `audit/journeys/admin/03-tag-and-bulk-action-ads.md` J8
- Free `audit/journeys/customer/01-ad-renders-on-frontend.md` J11
- Free `audit/journeys/customer/02-click-tracking-records-event.md` J11
- Free `audit/journeys/customer/03-partnership-inquiry-submission.md` J10
- Free `audit/journeys/customer/04-advertiser-sees-where-credits-went.md` J6
- Free `audit/journeys/security/01-rest-permission-gates.md` J8
- Free `audit/journeys/security/02-setup-wizard-blocks-non-admins.md` J1
- Free `audit/journeys/security/03-advertiser-cannot-reach-another-advertiser.md` J6
- Pro `audit/journeys/upscale/01-frequency-cap-chain.md` J8
- Pro `audit/journeys/upscale/02-settings-bridge-link-cloak.md` J8
- Pro `audit/journeys/upscale/03-credits-then-analytics-write-path.md` J8
- Pro `audit/journeys/upscale/04-pro-deactivation-graceful.md` J8
- Pro `audit/journeys/upscale/05-activation-order-determinism.md` J8

## Coverage matrix (fill at each cycle)

| | One-time | Per click | Per 1,000 views | Managed | Owner |
|---|---|---|---|---|---|
| Discover and sign up | J2 | J3 | J4 | J7 | J1 |
| Buy and pay | J2 | J3 | J4 | J7 | J8 |
| Review outcomes | J5 | J5 | J5 | J7 | J8 |
| Running results | J2 | J3 | J4 | J7 | J8 |
| End and money back | J2 | J3 | J4 | J7 | J8 |

Each cell is Pass, Gap (with card id) or Not walked (with reason). A release needs no Gap rated Stuck or Worried.

## Report (per cycle)

One page per cycle: the journey road (stops coloured Smooth, Bumpy, Stuck or Worried), each stop's expectation vs what happened, screenshots, and a ranked fix list. Every finding becomes a card titled with its journey and step, e.g. "[J3 Review] Per-click budget not held at send".

## Card rules

- A card names its journey and step. A card without one is either attached to a journey or questioned.
- Ready for Testing means the developer re-walked that journey as the persona, from $0, in all pricing types it touches.
- QA passes a card only after re-walking the whole journey, not just the changed screen.
