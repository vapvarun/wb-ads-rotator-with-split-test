# Partnership Inquiry Form

Accept inbound link-partnership requests (paid link, link exchange, sponsored post) through a structured on-site form instead of email back-and-forth. Submissions land in **Ad Manager -> Short Links -> Partnerships**, where you accept, reject or mark each one as spam. You get an email for every new request, and the requester is emailed your decision.

## Add the form

Drop this shortcode on any page (an "Advertise" or "Work with us" page works well):

```
[wbam_partnership_inquiry]
```

## Default form fields

| Field | Required | Purpose |
|-------|----------|---------|
| Your name | Yes | Contact name |
| Email address | Yes | Where your decision is sent |
| Your website URL | Yes | The partner's site |
| Request type | Yes | Paid link, Link exchange, or Sponsored or guest post |
| Page for the link (optional) | Off by default | A published page they want the link on (turn on with `show_target_page`) |
| Anchor text | Optional | The exact text they want linked |
| Budget from / Budget up to | Optional | A budget range for paid placements, in your site currency; "up to" must not be below "from" |
| Message | Optional | Free-form pitch |

## Shortcode attributes

All attributes are optional.

```
[wbam_partnership_inquiry
    title="Partner with Us"
    description="Tell us about your partnership idea."
    show_budget="yes"
    show_target_page="yes"
    show_anchor="yes"
    show_message="yes"
    button_text="Send Inquiry"
    class="my-custom-form" ]
```

| Attribute | Values | Default |
|-----------|--------|---------|
| `title` | Any text | `Link partnership request` |
| `description` | Any text | `Interested in a link partnership? Fill out the form below and we will get back to you.` |
| `show_budget` | `yes` / `no` | `yes` |
| `show_target_page` | `yes` / `no` | `no` |
| `show_anchor` | `yes` / `no` | `yes` |
| `show_message` | `yes` / `no` | `yes` |
| `button_text` | Any text | `Send request` |
| `class` | CSS class | (empty) |

## Anti-abuse

The form is nonce-protected and sanitized server-side. The same email and website URL cannot send another request within 24 hours: the form tells them "You sent a request recently" and how long to wait. Developers can change the window with the `wbam_partnership_form_duplicate_hours` filter (0 turns the check off).

## Next steps

- [Link Management](../features/040-link-management.md)
- [Link Shortcodes](010-link-shortcodes.md)
