# LPCMS

Landing Page CMS — a flat-file, single-entry PHP CMS with a React-powered one-page frontend, JSON content storage, visual inline editing, optional AVIF image processing with safe JPG/PNG fallback, optional blog/product catalogues, and quote-basket forms.

LPCMS is designed for fast landing pages, small business websites, product pages, portfolios, service websites, galleries, and blogs where you want a lightweight CMS without a database. The application logic lives in `index.php`; content, theme settings, SEO options, menus, redirects, and sections are stored in JSON.

## Main idea

LPCMS works like a compact headless CMS:

- PHP handles the server-side shell, API, admin login, file writing, SEO metadata, redirects, and `.htaccess` synchronization.
- React renders the public one-page website and admin editing interface in the browser.
- JSON stores pages, blog posts, products, menu items, language settings, gallery items, forms, SEO settings, theme options, and library toggles.
- Apache/LiteSpeed `.htaccess` rules provide clean SEO URLs, compression, cache headers, security headers, and protection for JSON/private files.

The goal is to keep deployment simple: upload the project to PHP hosting, open the site, configure admin email access, and edit content inline.

## What is new in v0.6.2

This is a media upload hotfix release.

- JPG, PNG, GIF, WebP, AVIF, HEIC, and HEIF uploads no longer fail when the server has no AVIF encoder.
- LPCMS still tries browser AVIF conversion first, then server Imagick, GD, ImageMagick CLI, and ffmpeg.
- If AVIF conversion is unavailable, the original safe image file is saved and returned to the editor instead of blocking the upload.
- Media upload messages now show the actual saved format, such as JPG, PNG, WebP, or AVIF.

## What is new in v0.6.1

This is a hotfix release for the v0.6.0 admin panel.

- Fixed React minified error #310 in the admin panel by keeping React hook order stable before/after login.
- The admin panel can now open from `/?admin` without crashing after the super-admin or editor session becomes active.
- No database or extra PHP application files are added; the CMS logic remains in `index.php`.

## What is new in v0.6.0

This package adds mobile app installation support, a page cache/maintenance area, and a stronger role-based administrator model.

- Mobile app installation guides are available at `/?install=android` and `/?install=apple`.
- `index.php` now generates the PWA manifest and service worker endpoints as `/manifest.webmanifest` and `/service-worker.js`; no extra app PHP files are needed.
- Super admin login is now opened with `/?admin`.
- Super admin password is fixed as `LPCMS@admin`, then a random 5-character confirmation code is emailed to `raivis@63.lv`.
- Client/editor users still login only with secure email links.
- Super admin can add, remove, enable, and disable editor users from the Users tab.
- Editors can change basic website content, products, blogs, media, SEO text, and forms, but protected settings are preserved server-side.
- New App tab controls the mobile app name, icon URL, colors, install links, and offline message.
- New Cache tab controls anonymous HTML page cache, cache TTL, auto-clear-on-save, cleanup age, and media/cache statistics.
- Media settings now expose browser resize width, AVIF quality, and browser-side AVIF conversion toggle.
- The package now includes `assets/cache/` for generated cache files.

The v0.5.0 features remain included:

- Direct visual image replacement on live sections and admin image fields.
- Image uploads are converted to compressed AVIF and resized proportionally when the browser or server supports AVIF.
- Browser-side AVIF conversion is attempted first; PHP GD, Imagick, ImageMagick CLI, and ffmpeg are supported as server fallbacks.
- If no AVIF encoder exists on the server and the browser cannot send AVIF, LPCMS now saves the original safe JPG/PNG/GIF/WebP/HEIC/HEIF file instead of failing the upload.
- The Media tab has a visual drag-and-drop uploader and reports output format, dimensions, and file size.
- Visual rich text editor tools for headings, bold, italic, underline, lists, links, images, clear formatting, and source HTML.

The visual and editing improvements from v0.4.0 remain included:

- Softer Bootstrap/iLanding-style frontend design with lighter typography, smoother spacing, card animations, gradient panels, and more modern buttons.
- Cleaner Tabler-inspired admin panel with card groups, icon tabs, softer controls, and better form spacing.
- Editable homepage sections: stats, features, process/timeline, pricing cards, and FAQ accordion.
- Existing editable sections remain: hero, about, services, gallery, testimonials, products, blog, contact, CTA, and footer.
- Blog and product admin editors include rich body editing, slugs, SEO fields, modal content, galleries, pricing/discount fields, buy/quote logic, and quote basket behavior.


## Current package structure

```text
lpcms/
├── index.php              # Main CMS application, API, admin, frontend shell
├── data.json              # Editable content and configuration
├── .htaccess              # SEO URLs, performance, security, cache/compression rules
├── mail-test.php          # Localhost-only development mail diagnostic
├── README.md              # Project documentation
└── assets/
    ├── .htaccess          # Blocks script execution and protects uploaded files
    ├── cache/             # Generated anonymous page cache and temporary cache files
    ├── css/               # Optional generated/custom CSS files
    ├── docs/              # Documents and downloadable files
    ├── fonts/             # Local fonts
    ├── gallery/           # Gallery images
    ├── img/               # Site images, logos, hero images, section images
    ├── js/                # Optional local JavaScript files
    └── uploads/           # General CMS uploads
```

When installed on a writable server, LPCMS can automatically create missing runtime files and directories, including `data.json`, `.htaccess`, `assets/.htaccess`, and the asset subdirectories.

## Requirements

- PHP 8.0 or newer.
- Apache or LiteSpeed hosting for `.htaccess` URL rewrites.
- Writable project directory for automatic JSON, upload, and `.htaccess` generation.
- PHP `mail()` support for passwordless login links, or SMTP integration inside `cms_send_mail()`.
- Optional AVIF encoder for best media optimization: PHP GD with `imageavif()`, Imagick with AVIF support, ImageMagick with AVIF support, or ffmpeg with AV1/AVIF support. If AVIF is unavailable, normal JPG/PNG/GIF/WebP uploads still work and are saved as originals.
- HTTPS strongly recommended for admin login and secure cookies.

Nginx-only hosting can run the PHP application, but the `.htaccess` rules must be translated into an Nginx server block.

## Installation

1. Upload all package files to your hosting root or subdirectory.
2. Open `index.php` and replace the included generated secret with a unique value for the deployed website:

```php
define('CMS_SECRET', 'your-unique-random-64-character-or-longer-secret');
```

3. Confirm the super administrator settings in `index.php`:

```php
define('BREAKGLASS_PASSWORD', 'LPCMS@admin');
define('BREAKGLASS_ADMIN_EMAIL', 'raivis@63.lv');

const ADMIN_EMAILS = [
  'raivis@63.lv',
];
```

4. Open the website in your browser.
5. LPCMS creates missing JSON/config directories automatically when permissions allow it.
6. Confirm that PHP `mail()` or your SMTP replacement can deliver mail to `raivis@63.lv`.
7. Open `/?admin`, enter `LPCMS@admin`, then enter the 5-character code sent to `raivis@63.lv`.
8. Add editor/client users from the Users tab.
9. Editors can login from the footer user icon with secure email links.
10. Start editing text and replacing images directly on the page.

If an entered editor email is not added by the super admin, the login modal shows an access message asking the user to contact the administrator.

## Admin login

LPCMS supports two administrator roles.

### Super administrator

The super administrator controls protected settings, users, server/cache settings, libraries, redirects, and raw JSON.

Super admin login flow:

1. Open `/?admin`.
2. Enter the super admin password: `LPCMS@admin`.
3. LPCMS generates a random 5-character code.
4. The code is emailed only to `raivis@63.lv`.
5. Enter the code within 10 minutes.
6. LPCMS opens the admin panel with the `super` role.

The super admin can add and remove editor/client users from the Users tab. Only the super admin should have access to user management, server settings, cache settings, library settings, redirects, and raw JSON.

### Editor / client users

Editors are added by the super admin and login only by secure email link.

Editor flow:

1. User clicks the footer admin icon.
2. Login modal asks for an email address.
3. `index.php` checks the email against JSON-managed active users.
4. If approved, a signed secure login URL is generated.
5. The login link is emailed to the user.
6. The user opens the link and receives an editor session.

Editors can change normal site content, products, blog posts, media, SEO text, and form content. Protected settings are preserved on the server even if an editor attempts to change them manually.

For production, confirm that outgoing email works reliably on your hosting. SMTP is recommended if PHP `mail()` is disabled or unreliable.

## Public website functionality

LPCMS is built for a modern one-page landing page layout with optional blog/product detail URLs.

Included public sections:

- Header with logo/image replacement.
- JSON-powered menu with dropdown submenu support.
- Language selector from JSON.
- Ajax-style search across one-page content.
- Responsive hamburger navigation below XL breakpoint.
- Hero slider or static hero when only one slide exists.
- About section with image and editable rich text.
- Stats counters for proof points and metrics.
- Feature blocks with icons, text, and visual panel.
- Services cards with load-more option.
- Process/timeline section.
- Pricing card section.
- FAQ accordion section.
- Gallery grid with load-more option and lightbox support.
- Testimonials cards with load-more option.
- Blog section with load-more option and modal/detail support.
- Product section with admin enable/disable option, 8 homepage items by default, 4-per-row desktop grid, load-more button, modal/detail support, prices, discounts, gallery images, buy buttons, quote buttons, and quote basket.
- Contact section with Google Maps embed and contact details box.
- CTA section with modal form.
- Footer with copyright, menu, social follow icons, and scroll-up button.


## Product catalogue and quote basket

LPCMS products can be used like blog posts, but with commerce-style fields and actions. The products section is optional and can be enabled or disabled from the admin panel.

Default product behaviour:

- Initial homepage display shows `products.homeLimit`, set to 8 by default.
- Load more adds `products.batch`, set to 4 by default.
- Desktop product grid uses Bootstrap 4-per-row layout with `col-lg-3`.
- Each product has a clean SEO URL such as `/product/product-slug`.
- Each product opens in a modal window from the homepage grid.
- Detail pages and modals can show title, description, main image, gallery images, SKU, price, old price, discount label, feature list, buy button, add-to-quote button, and social share links.

Important product JSON fields:

```json
{
  "title": "Starter Website",
  "slug": "starter-website",
  "sku": "LPCMS-STARTER",
  "price": 550,
  "oldPrice": 690,
  "discountLabel": "-20%",
  "currency": "EUR",
  "image": "/assets/img/product.jpg",
  "gallery": ["/assets/img/product-1.jpg", "/assets/img/product-2.jpg"],
  "text": "Short card text.",
  "body": "<p>Full product description.</p>",
  "features": ["Feature one", "Feature two"],
  "buyUrl": "#contact",
  "buyButton": true,
  "quoteButton": true,
  "seo": {
    "title": "Starter Website",
    "description": "Starter website product page.",
    "image": "/assets/img/product.jpg"
  }
}
```

Button rules:

- If `products.showBuyButton` is enabled and product `price` is greater than `0`, the Buy button can be shown.
- If product `price` is `0`, the Buy button is hidden and the quote flow is used.
- If `products.showQuoteButton` is enabled and product `quoteButton` is not false, the Add to quote button is shown.
- Product-level `buyButton` and `quoteButton` can override whether actions appear on individual products.

Quote basket flow:

1. Visitor clicks **Add to quote** on one or more products.
2. A floating quote basket button appears.
3. Basket modal lists all selected products with title, SKU, and price/price-on-request.
4. Visitor clicks **Send quote request**.
5. Contact form opens with all basket products inserted into the message textarea.
6. On successful form submission, the quote basket is cleared.

This is designed for service/product catalogues where some items can be sold directly and others require quotation.

## Inline editing

When logged in as admin, content can be edited directly from the page. The admin UX is intended to feel lightweight and fast, similar to inline landing page builders.

Editable areas include:

- Logo and header settings.
- Menu items and submenu items.
- Hero slides.
- Section headings and body text.
- About image/text.
- Services cards.
- Gallery items.
- Testimonials.
- Blog posts.
- Product posts/catalogue items, including prices, discounts, gallery, buy/quote buttons, and SEO fields.
- Contact details.
- CTA text/forms.
- Footer links/social links.
- SEO fields.
- Theme settings.
- Library toggles.
- Redirects.

## Click and drag image replacement

When an administrator is logged in, editable image areas receive a dashed outline. Hover over an existing image, click an empty gradient block, or drag an image file directly onto the area.

Supported visual replacements include:

- Hero slide images.
- About and Features visual panels.
- Feature, service, and process icon blocks.
- Gallery images.
- Testimonial photos.
- Product and blog card images.
- Page/detail images.
- Logo, section, product, and blog image controls inside the admin panel.

Upload processing:

1. The browser attempts to resize the image proportionally to a maximum width of 1920 pixels and encode it as AVIF at a compressed quality setting.
2. If browser AVIF encoding is unavailable, the original image is sent to the server.
3. The server tries Imagick, GD, ImageMagick CLI, and ffmpeg in that order until an AVIF encoder succeeds.
4. If no AVIF encoder is available, LPCMS saves the original safe image file instead of blocking the upload.
4. The saved filename always ends in `.avif` for image targets.
5. The JSON image path is updated in the editor; use **Save JSON** to publish the content change.

Accepted source formats are JPG/JPEG, PNG, GIF, WebP, AVIF, HEIC, and HEIF. SVG uploads are intentionally not accepted through the image endpoint. PDF files remain available through the `assets/docs/` target.

## JSON content storage

LPCMS stores content in `data.json`. This file is created automatically if missing.

Typical data stored in JSON:

- Site settings.
- Languages.
- Header and footer configuration.
- Navigation/menu tree.
- Landing page sections.
- Blog posts.
- Products, product gallery, prices, discounts, buy URLs, quote settings, and quote basket submissions.
- Gallery items.
- Testimonials.
- Forms.
- SEO metadata.
- Theme tokens.
- Library settings.
- Redirect rules.

The `.htaccess` file blocks direct public access to JSON files where supported by Apache/LiteSpeed.

## SEO URL structure

The package supports clean URLs through `.htaccess` rewrite rules.

Supported URL patterns:

```text
/blog/post-slug
/post/post-slug
/product/product-slug
/products/product-slug
/page/page-slug
/pages/page-slug
```

Optional short page URLs can also resolve page slugs, for example:

```text
/privacy-policy
/about-company
```

Internally, all requests still route through `index.php`. The PHP file detects the route, loads the matching JSON content, and outputs the correct server-side SEO metadata before React renders the page.

## SEO features

LPCMS includes SEO settings for landing pages, blog posts, product pages, and JSON-managed pages.

Supported SEO options include:

- SEO title.
- Meta description.
- Meta robots value.
- Canonical URL.
- Open Graph title/description/image.
- Blog/product/page slug.
- Server-side metadata rendering.
- JSON-LD structured data for supported content types.
- Redirect management.
- Clean URLs with `.htaccess`.

For best SEO results, use unique titles and descriptions for every blog post, product, and page.

## `.htaccess` sync

LPCMS can create and synchronize `.htaccess` rules from the admin/server settings while keeping the application itself in `index.php`.

The generated root `.htaccess` includes:

- Clean URL routing to `index.php`.
- `data.json` protection.
- Directory listing prevention.
- Static asset cache headers.
- Gzip/Brotli compression when supported.
- MIME type hints for modern assets.
- Basic security headers.
- Canonical index routing.

Custom rules should be placed outside the managed block:

```apache
# BEGIN FlatCMS
# generated LPCMS rules
# END FlatCMS
```

This allows LPCMS to update its own rules without deleting your custom server rules.

## Assets directory

The `assets/` directory is organized for clean media management:

- `assets/img/` for logos, hero images, section images, and general public images.
- `assets/gallery/` for gallery/lightbox images.
- `assets/uploads/` for general CMS uploads.
- `assets/docs/` for documents and downloads.
- `assets/fonts/` for local fonts.
- `assets/css/` for generated or custom CSS.
- `assets/js/` for optional local scripts.

The `assets/.htaccess` file disables PHP/script execution inside uploads and blocks dangerous file types where Apache/LiteSpeed supports the rules.

Image uploads placed in `assets/img/`, `assets/gallery/`, or `assets/uploads/` are normalized to AVIF when conversion is available. If AVIF conversion is unavailable, original JPG/PNG/GIF/WebP files are accepted and saved. Document uploads to `assets/docs/` remain PDF files.

## Theme settings

Theme settings are stored in JSON and applied dynamically.

Common theme controls:

- Brand color.
- Accent color.
- Background color.
- Text color.
- Border radius.
- Grid/container class.
- Button style.
- Section spacing.
- Custom CSS.
- Optional SCSS source storage/build settings.

LPCMS is designed around Bootstrap-compatible layout classes, so landing page sections can use Bootstrap grid patterns.

## Optional frontend libraries

The CMS can connect or disconnect optional libraries from admin settings.

Typical library toggles:

- Bootstrap.
- Bootstrap Icons.
- GLightbox/lightbox gallery.
- AOS animation.
- hCaptcha.
- Google Analytics after cookie consent.
- Optional SCSS builder setting.

Disabling unused libraries can improve speed and page score.

## Forms and hCaptcha

LPCMS includes modal/contact form support. hCaptcha can be enabled from admin settings.

For production forms, configure:

- Recipient email.
- Success/error messages.
- hCaptcha site key and secret.
- Spam protection.
- Privacy/cookie text.
- SMTP or trusted mail transport.

## Cookies and Google Analytics

LPCMS supports a cookie consent banner and delayed Google Analytics loading.

Recommended setup:

1. Add your GA measurement ID in settings.
2. Enable the cookie banner.
3. Load analytics only after visitor consent.
4. Link your privacy/cookie page in the footer.

## Redirects

Redirects are stored in JSON and managed from admin settings.

Use redirects for:

- Old page URLs.
- Changed blog slugs.
- Changed product slugs.
- Campaign URLs.
- Removing `/index.php` from public links.

Where possible, use permanent `301` redirects for moved content.

## Mobile app / PWA install

LPCMS can show mobile installation instructions without adding extra PHP application files.

Public install URLs:

```text
/?install=android
/?install=apple
```

Generated app endpoints:

```text
/manifest.webmanifest
/service-worker.js
```

These endpoints are served by `index.php` and mapped through `.htaccess`. The App admin tab controls:

- mobile app enabled/disabled state;
- app name and short name;
- app icon URL;
- theme/background colors;
- Android and Apple install URLs;
- offline message.

When enabled, visitors see an Install button and the site registers a service worker on HTTPS or localhost.

## Cache and media maintenance

The super admin Cache tab includes:

- anonymous HTML page cache toggle;
- cache TTL in seconds;
- automatic cache clearing after saving JSON;
- cleanup age for old cache files;
- refresh stats;
- clear cache;
- clean old cache;
- media/cache directory size statistics.

The Media settings in the Cache tab include:

- browser resize maximum width;
- browser AVIF quality;
- browser-side AVIF conversion toggle.

Uploaded images continue to be validated and converted by the server. Existing media can be scanned from the maintenance stats panel so you can see storage size by directory.

## Performance notes

The generated `.htaccess` improves speed by enabling:

- Long cache lifetime for static files.
- Compression for text assets.
- Modern MIME types.
- Directory listing prevention.
- Cleaner canonical URLs.

Additional performance recommendations:

- Use the inline image controls or Media tab so images are automatically optimized to AVIF when available, with safe original-format fallback on hosts without AVIF support.
- Disable unused frontend libraries.
- Keep gallery image dimensions reasonable.
- Use a CDN for high-traffic sites.
- Enable server-side HTTPS and HTTP/2 or HTTP/3 where available.

## Security notes

LPCMS is intentionally simple, but production sites should still be hardened.

Recommended production checklist:

- Change `CMS_SECRET` before launch.
- Use a strong random secret of at least 64 characters.
- Add editor/client users only from the super admin Users tab.
- Keep `BREAKGLASS_ADMIN_EMAIL` set to `raivis@63.lv` or another protected super admin mailbox.
- Serve the site over HTTPS.
- Confirm `.htaccess` protection is working.
- Keep file permissions tight.
- Back up `data.json` and `assets/` regularly.
- Use SMTP for login links, verification codes, and form mail.
- Keep the built-in login throttling enabled and add server/CDN rate limiting for public production sites.
- Treat the `/?admin` password as the first step only; mailbox security and the one-time code provide the essential second factor.
- Review custom HTML embeds before publishing.

## Backup

To back up an LPCMS website, copy:

```text
data.json
assets/
index.php
.htaccess
```

The most important runtime files are `data.json` and `assets/`, because those contain content and uploaded media.

## Development naming

This project is named `lpcms` based on the repository name:

```text
raivis-kalnins/lpcms
```

Future ZIP packages should use the same naming convention, for example:

```text
lpcms.zip
lpcms-v0.1.0.zip
lpcms-YYYY-MM-DD.zip
```

## Roadmap ideas

Possible next improvements:

- First-class tabs block manager.
- Product variants and related products manager.
- More advanced media optimizer/unused-media cleanup workflow.
- Sitemap XML generator.
- Robots.txt generator.
- Better image crop/resize workflow.
- SMTP settings UI.
- Backup/export/import tools.
- More granular user roles.
- Optional local build for React/Bootstrap assets.

## License

Add your preferred license before public release.
