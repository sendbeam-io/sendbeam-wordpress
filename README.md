# SendBeam for WordPress

![SendBeam for WordPress](.wordpress-org/banner-1544x500.png)

Grow your email list from your WordPress site with [SendBeam](https://sendbeam.io): sign-up forms, pop-ups,
opt-ins, WooCommerce events, and your site's own email sent from your verified domain.

- **Install it:** [wordpress.org/plugins/sendbeam](https://wordpress.org/plugins/sendbeam/)
- **Read the guides:** [sendbeam.io/docs/wordpress](https://sendbeam.io/docs/wordpress)
- **See what changed:** [CHANGELOG.md](CHANGELOG.md)

Requires WordPress 6.1 or later and PHP 7.4 or later. Works with the SendBeam Free plan.

## What it does

| To do this | Go to |
| --- | --- |
| Set up a goal by answering a few questions | SendBeam → Quick actions |
| Put a form in a post, page or template | The **SendBeam Form** block, or a shortcode |
| Add a form to every post, or to chosen categories | SendBeam → Forms |
| Show a pop-up | SendBeam → Pop-ups |
| Ask people to subscribe when they register, comment or check out | SendBeam → Audience |
| Add sign-ups from Contact Form 7, Elementor Pro, WPForms, Gravity Forms or Fluent Forms | SendBeam → Audience |
| Email new posts, or a daily or weekly round-up | [Email new posts](https://sendbeam.io/docs/wordpress/email-new-posts) |
| Bring subscribers from MailPoet, The Newsletter Plugin or Email Subscribers & Newsletters | [Import subscribers](https://sendbeam.io/docs/wordpress/import-subscribers) |
| Send WordPress email from your own domain, and see a log of it | SendBeam → Site email |
| Send WooCommerce orders, carts, product views and products to SendBeam | SendBeam → E-commerce |
| Find out why something is not working | SendBeam → Help, or Tools → Site Health |

Forms are the ones you build in SendBeam, so a change there shows on your site without editing a page. Nobody is
subscribed without asking: opt-in boxes are never ticked in advance.

## Languages

The plugin speaks 39 languages as well as English, including right-to-left layouts for Arabic and Hebrew. It
follows the language of the site, and of each person in wp-admin.

## Install

In wp-admin, go to **Plugins → Add New**, search for "SendBeam", then install and activate it.

To build the plugin from this repository:

```bash
git clone https://github.com/sendbeam-io/sendbeam-wordpress
cd sendbeam-wordpress && bin/build-zip.sh     # makes build/sendbeam.zip
```

A short guide opens the first time you activate it. Press **Connect SendBeam**, then sign in or create your account,
and choose what this site may do. You can skip any step and come back to it from the Overview.

## Shortcodes

```
[sendbeam_form]                                        the default form
[sendbeam_form id="8f3c…" height="640" title="Join the list"]
[sendbeam_contact]                                     the default contact form
[sendbeam_contact id="8f3c…" height="700"]
[sendbeam_popup_button label="Subscribe" class="wp-element-button"]
```

Any element with `data-sendbeam-open="<form id>"` also opens that form as a pop-up.

## API key permissions

Connecting sets these up for you. If you make a key yourself, give it only what you use.

| Permission | Needed for |
| --- | --- |
| `forms:read` | Listing your forms on the plugin's screens and in the block |
| `lists:read` | The Audience screen and its subscriber counts |
| `contacts:read`, `contacts:write`, `lists:write` | Opt-in boxes, and sign-ups from other form plugins |
| `tags:read`, `tags:write` | Adding a tag to sign-ups from another form plugin |
| `domains:read` | Showing your sending domain and its DNS records |
| `transactional:send` | Site email |
| `ecommerce:read`, `ecommerce:write` | WooCommerce events and the product catalogue |

Save the key under **SendBeam → Settings → Advanced**, or define `SENDBEAM_API_KEY` in `wp-config.php` to keep it out
of the database.

## For developers

```php
// Do not open the set-up guide when the plugin is activated.
add_filter( 'sendbeam_setup_wizard', '__return_false' );
```

```js
// Someone submitted a SendBeam form on the page.
document.addEventListener( 'sendbeam:submitted', ( e ) => console.log( e.detail.formId ) );
```

There is no build step. Run the checks with:

```bash
php -l sendbeam.php
php tests/smoke.php
```

Every pull request is also checked against the WordPress coding standards and
[Plugin Check](https://github.com/WordPress/plugin-check-action). See [CONTRIBUTING.md](CONTRIBUTING.md) before you
start.

## Privacy and security

What the plugin sends to SendBeam, and when, is listed under **External service** in [readme.txt](readme.txt). To
report a security problem, follow [SECURITY.md](SECURITY.md) and do not open an issue.

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).
