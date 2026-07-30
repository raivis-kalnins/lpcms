# LPCMS

**Landing Page CMS** - a flat-file, one-entry PHP CMS with a React-powered frontend, JSON content storage, inline editing, optional blog, optional shop/catalogue, product modals, cart, quote basket, PWA install pages, cache tools, media tools, and SEO-friendly URLs.

LPCMS is built for fast landing pages, company websites, product catalogues, small shops, portfolios, blogs, galleries, service websites, and campaign pages where you want a CMS without a database.

The main application is still **one PHP file: `index.php`**. Content and settings are stored in `data.json`. The included `.htaccess` files only handle SEO URLs, performance headers, security rules, and asset protection.

---

## Current version

**v0.7.4 - Colour swatch UI hotfix**

This hotfix keeps the v0.7.x shop/catalogue functionality and improves colour attributes so colour filters, product badges, and product variation choices show visual swatches/chips instead of plain text labels.

Highlights:

- Optional admin-side Shop mode.
- Products can still work as simple landing-page cards or as a full catalogue.
- Product archive/catalogue section named **Your Products**.
- Fast React/Ajax product search.
- Search by title, product ID, SKU, category, brand, tags, attributes, and variation data.
- Category filter.
- Attribute/variation filters, such as colour, size, material, capacity, package, etc.
- Colour filters render as clickable colour swatches instead of normal text dropdown options.
- Product modal for every product.
- Product galleries.
- Simple and variable products.
- Variation-specific SKU, attributes, price, old price, stock, and image.
- Discounts and old price display.
- Cart for priced products.
- Quote basket for quote-only products.
- Price `0` products are quote-only.
- Direct bank transfer / direct debit instructions for order forms.
- Cart and quote items are inserted into the form textarea automatically.
- Catalogue grid: desktop 4 per row, tablet 2 per row, mobile 1 per row.
- Initial catalogue items: 12.
- Load more: 12 more products.

---

## Project idea

LPCMS works like a compact headless CMS:

- PHP serves the HTML shell, SEO metadata, APIs, admin login, file uploads, JSON saving, redirects, form delivery, cache, and server config sync.
- React renders the one-page public website, inline editing UI, admin panel, catalogue filters, modals, cart, and quote basket.
- JSON stores the website content and configuration.
- Apache/LiteSpeed `.htaccess` adds pretty URLs, compression, caching, security headers, and JSON protection.

No MySQL database is required.

---

## Package structure

```text
lpcms/
├── index.php              # Main CMS app, API, admin, frontend shell, SEO, uploads, forms
├── data.json              # Site content, sections, users, settings, products, posts, SEO
├── .htaccess              # Clean URLs, cache, compression, protection, security headers
├── mail-test.php          # Local mail diagnostic helper
├── README.md              # Documentation
└── assets/
    ├── .htaccess          # Blocks script execution in assets/uploads
    ├── cache/             # Generated anonymous page cache files
    ├── css/               # Optional custom/generated CSS
    ├── docs/              # Documents and downloads
    ├── fonts/             # Local fonts
    ├── gallery/           # Gallery images
    ├── img/               # Logo, hero, section, product, and general images
    ├── js/                # Optional custom JavaScript
    └── uploads/           # General uploaded media
```

When installed on a writable server, LPCMS can create missing runtime directories and files automatically.

---

## Requirements

Recommended:

- PHP 8.0 or newer.
- Apache or LiteSpeed hosting for `.htaccess` rewrite support.
- HTTPS enabled.
- Writable project directory for JSON saving, upload folders, cache, and `.htaccess` sync.
- PHP `mail()` or custom SMTP inside `cms_send_mail()`.

Optional but useful:

- GD or Imagick for image handling.
- GD/Imagick/ImageMagick/ffmpeg with AVIF support for AVIF conversion.
- If AVIF is unavailable, JPG, PNG, GIF, and WebP uploads still work and are saved safely as originals.

Nginx can run the PHP app, but `.htaccess` rules must be translated into an Nginx server block.

---

## Installation

1. Upload the complete `lpcms/` package to your hosting root or subdirectory.
2. Open `index.php` and change the secret:

```php
define('CMS_SECRET', 'your-unique-random-64-character-or-longer-secret');
```

3. Confirm the super admin settings:

```php
define('BREAKGLASS_PASSWORD', 'LPCMS@admin');
define('BREAKGLASS_ADMIN_EMAIL', 'raivis@63.lv');

const ADMIN_EMAILS = [
  'raivis@63.lv',
];
```

4. Open the website in the browser.
5. Open super admin with:

```text
/?admin
```

6. Enter the super admin password:

```text
LPCMS@admin
```

7. LPCMS sends a 5-character confirmation code to the super admin email.
8. Enter the code and log in.
9. Add editor/client users from the Users tab if needed.
10. Start editing content inline or from the admin panel.

---

## Login and user roles

LPCMS supports two admin login flows.

### Super admin

Super admin is opened through:

```text
/?admin
```

Flow:

1. Super admin enters the password `LPCMS@admin`.
2. LPCMS sends a 5-character code to `raivis@63.lv`.
3. Super admin enters the code.
4. Super admin gets full access.

Super admin can:

- Edit all content.
- Edit site settings.
- Edit SEO settings.
- Manage forms.
- Manage shop/catalogue settings.
- Manage app/PWA settings.
- Manage cache and media settings.
- Manage libraries.
- Manage redirects.
- Manage `.htaccess` sync.
- Add, remove, enable, and disable editor users.
- Access JSON editor.

### Editor/client users

Editors do not use the fixed super admin password. They log in through secure email login links.

Flow:

1. Editor clicks admin icon or opens login.
2. Editor enters email.
3. Email must exist in the editor/user list added by super admin.
4. LPCMS sends a secure login link.
5. Editor opens the link and can edit allowed content.

Editors can change basic website content, posts, products, media, forms, and SEO content, but protected system settings are preserved server-side.

---

## Public website sections

LPCMS is a one-page landing CMS with optional detail routes for posts, pages, and products.

Default editable sections:

- Header.
- Hero slider or static hero.
- About.
- Stats.
- Features.
- Services.
- Process/timeline.
- Gallery.
- Testimonials.
- Products / catalogue / shop.
- Pricing.
- Blog.
- FAQ accordion.
- Contact.
- CTA.
- Footer.

All sections can be shown or hidden from the admin panel.

---

## Header and navigation

Header functionality:

- Logo text or logo image.
- Inline logo image replacement.
- JSON-powered menu.
- Menu items and submenus.
- Smooth scroll links for one-page sections.
- Language selector from JSON.
- Ajax-style site search.
- Hamburger menu below XL screen size.

---

## Hero section

Hero functionality:

- One slide = static hero.
- Multiple slides = animated slider.
- First slide uses the main `h1`.
- Later slides can visually use `.h1` style without creating multiple page-level `h1` elements.
- Background/side image can be replaced inline.
- Button text and URL are editable.
- Hero text is editable inline.

---

## Visual inline editing

When logged in, admins can edit directly on the live page.

Editable content includes:

- Headings.
- Paragraphs.
- Section text.
- Card titles.
- Card descriptions.
- CTA text.
- Blog content.
- Product content.
- Pricing features.
- FAQ answers.
- Gallery metadata.
- Contact details.
- Footer text.

Click the editable area, type, and save JSON from the admin panel.

---

## Rich text editor

LPCMS includes a lightweight built-in Tiptap-style visual editor without requiring Node, npm, or a build step.

Editor tools include:

- Paragraph.
- Heading 2.
- Heading 3.
- Bold.
- Italic.
- Underline.
- Strikethrough.
- Bullet list.
- Numbered list.
- Quote.
- Align left.
- Align center.
- Align right.
- Link.
- Unlink.
- Insert image by URL.
- Upload and insert image.
- Clear formatting.
- HTML/source editing.

The rich editor is used for longer HTML fields such as About body, CTA body, blog body, and product body.

---

## Inline image replacement

Admins can replace images directly on the live website or inside admin tabs.

Supported image areas include:

- Logo image.
- Hero images.
- About image.
- Feature image.
- Service/card images where configured.
- Gallery images.
- Testimonial photos.
- Product images.
- Product gallery images.
- Modal/detail images.

Upload behaviour:

- Drag an image onto the image area or click the image edit overlay.
- LPCMS attempts AVIF conversion when supported.
- If AVIF is unavailable, LPCMS saves the original safe JPG, PNG, GIF, or WebP file.
- The JSON path is updated with the uploaded file URL.

---

## Blog functionality

Blog works as an optional section and as SEO-friendly detail pages.

Blog features:

- Enable/disable blog section.
- Blog cards on homepage.
- Load more button.
- Blog modal/detail view.
- Slug field.
- SEO title and meta description.
- Open Graph image.
- Rich body editor.
- Share icons.
- Clean route support.

Example blog URLs:

```text
/blog/post-slug
/post/post-slug
```

---

# Products, catalogue, and shop

The Products feature can run in two modes:

1. **Simple product section** - product cards, details modal, quote/buy buttons.
2. **Shop/catalogue mode** - product archive with search, filters, variations, cart, quote basket, and order form.

Admin can enable or disable Shop mode from the Products tab.

---

## Product section layout

Catalogue defaults:

- Section title: **Your Products**.
- Initial products: 12.
- Load more: 12 more.
- Desktop: 4 products per row.
- Tablet: 2 products per row.
- Mobile: 1 product per row.
- React/Ajax filtering without page reload.

Product card can show:

- Image.
- Title.
- Short description.
- Category.
- Brand.
- SKU.
- Price.
- Old price.
- Discount badge.
- Details button.
- Buy/add-to-cart button.
- Add-to-quote button.

---

## Product search

Product search is instant and React-based.

Search can match:

- Product title.
- Product ID.
- SKU.
- Category.
- Brand.
- Tags.
- Short text.
- Description/body.
- Attribute names.
- Attribute values.
- Variation SKU.
- Variation attributes.

Example searches:

```text
SKU-1001
red
large
starter kit
category name
brand name
```

---

## Product filters

Admin can define available categories and attributes in JSON/admin settings.

Catalogue filters can include:

- Category.
- Brand.
- Colour.
- Size.
- Material.
- Package.
- Capacity.
- Any custom product attribute added to JSON.

Filters work with product-level attributes and variation-level attributes.

---

## Product sorting

Available sort options:

- Default order.
- Title A-Z.
- Price low-high.
- Price high-low.

---

## Product modal view

Every product can open a modal without leaving the landing page.

Product modal can show:

- Main product image.
- Gallery thumbnails.
- Product title.
- Product ID.
- SKU.
- Category.
- Brand.
- Tags.
- Full description.
- Feature list.
- Price.
- Old price.
- Discount label.
- Stock label.
- Variation selector.
- Quantity field.
- Buy/add-to-cart button.
- Add-to-quote button.
- Social share links.

---

## Simple products

A simple product has one main SKU and one price.

Example:

```json
{
  "title": "Service Package",
  "slug": "service-package",
  "id": "P1001",
  "sku": "SP-1001",
  "type": "simple",
  "category": "Services",
  "brand": "LPCMS",
  "price": 120,
  "oldPrice": 150,
  "discountLabel": "-20%",
  "currency": "EUR",
  "image": "/assets/img/product.jpg",
  "gallery": [],
  "attributes": {
    "colour": "blue",
    "size": "standard"
  },
  "stock": 10,
  "inStock": true,
  "quoteButton": true,
  "buyButton": true
}
```

---

## Variable products

Variable products support multiple product variations.

Each variation can have:

- Variation ID.
- Variation SKU.
- Attributes.
- Price.
- Old price.
- Stock.
- Image.

Example:

```json
{
  "title": "T-Shirt",
  "slug": "t-shirt",
  "id": "P2001",
  "sku": "TSHIRT",
  "type": "variable",
  "category": "Clothing",
  "price": 0,
  "attributes": {
    "colour": ["Black", "White"],
    "size": ["S", "M", "L"]
  },
  "variations": [
    {
      "id": "P2001-BLK-M",
      "sku": "TS-BLK-M",
      "attributes": {
        "colour": "Black",
        "size": "M"
      },
      "price": 29,
      "oldPrice": 39,
      "stock": 5,
      "image": "/assets/img/tshirt-black.jpg"
    },
    {
      "id": "P2001-WHT-L",
      "sku": "TS-WHT-L",
      "attributes": {
        "colour": "White",
        "size": "L"
      },
      "price": 29,
      "oldPrice": 0,
      "stock": 3,
      "image": "/assets/img/tshirt-white.jpg"
    }
  ]
}
```

---

## Pricing and discounts

Product price logic:

- `price > 0` = priced product.
- `oldPrice > price` = old price is shown as crossed out.
- `discountLabel` = badge shown on card/modal.
- `price = 0` = quote-only product.

Button logic:

- If price is greater than `0`, Buy/Add to cart can be shown.
- If price is `0`, Buy/Add to cart is hidden and Add to quote is shown.
- Admin can enable both buttons where appropriate.
- Admin can make products quote-only by setting price to `0`.

---

## Cart functionality

Cart is used for priced products.

Cart features:

- Add product to cart.
- Select variation before adding.
- Choose quantity.
- Local browser storage for cart state.
- Floating cart button.
- Cart modal.
- Remove product line.
- Clear cart.
- Total calculation.
- Checkout/order request form.

LPCMS does not process card payments. The order is submitted through the form and can include direct bank transfer/direct debit instructions.

---

## Quote basket functionality

Quote basket is used for products that need a custom offer.

Quote features:

- Add to quote button.
- Price `0` products are quote-only.
- Floating quote basket button.
- Quote basket modal.
- Remove product line.
- Clear quote basket.
- Send quote request.
- All selected products are inserted into the form textarea automatically.

Quote line details can include:

- Product title.
- Product ID.
- SKU.
- Variation.
- Quantity.
- Price if available.

---

## Direct bank transfer / direct debit

LPCMS includes admin settings for direct bank transfer/direct debit style payment instructions.

Admin fields:

- Enabled/disabled.
- Payment title.
- Payment instructions.
- Account name.
- IBAN.
- SWIFT/BIC.
- Bank name.
- Reference prefix.

Typical flow:

1. Customer adds priced products to cart.
2. Customer opens cart and clicks checkout.
3. LPCMS opens the order form.
4. Cart lines are inserted into the form textarea.
5. Form submission is emailed and/or saved to JSON depending on settings.
6. Admin confirms the order and payment details manually.

This is a flat-file order request system, not a full payment processor.

---

## Product SEO URLs

Product detail routes are handled by `index.php` with `.htaccess` rewriting.

Examples:

```text
/product/product-slug
/products/product-slug
```

Server-side metadata can be generated for product routes:

- SEO title.
- Meta description.
- Canonical URL.
- Open Graph image.
- Product structured data where available.

---

## Pages and SEO URLs

LPCMS supports pretty routes for pages, posts, and products.

Examples:

```text
/page/page-slug
/pages/page-slug
/blog/post-slug
/post/post-slug
/product/product-slug
/products/product-slug
/privacy-policy
```

The `.htaccess` routes everything through `index.php`, and `index.php` detects the correct route and metadata.

---

## SEO functionality

SEO settings can be managed globally and per content item.

SEO features:

- Site title.
- Meta description.
- Robots meta.
- Canonical URL.
- Open Graph title.
- Open Graph description.
- Open Graph image.
- Blog metadata.
- Product metadata.
- Page metadata.
- Clean URLs.
- Redirects.
- JSON-LD structured data.
- Server-side metadata before React renders.

Recommended:

- Use one clear `h1` per page/route.
- Add unique titles/descriptions to products and blog posts.
- Use compressed product images.
- Keep slugs short and readable.

---

## Forms

LPCMS includes contact, CTA, quote, and order form flows.

Form features:

- Modal form support.
- Contact section form.
- CTA form.
- Quote request form.
- Cart/order request form.
- hCaptcha optional.
- Email delivery to configured recipients.
- Fallback to super admin email if recipient is empty.
- Multiple recipients separated by comma or semicolon.
- Reply-To header.
- Form submissions can be stored in JSON.
- Quote/cart products automatically go into the textarea.

If admin login emails work but forms do not, check the form recipient settings and hosting mail restrictions.

---

## hCaptcha

hCaptcha can be enabled from admin settings.

Recommended production setup:

- Add hCaptcha site key.
- Add hCaptcha secret key.
- Enable hCaptcha for public forms.
- Test after deployment.

---

## Gallery

Gallery features:

- Grid layout.
- Load more.
- Inline image replacement.
- Lightbox support if library is enabled.
- Images stored in `assets/gallery/` or selected upload directory.

---

## Testimonials

Testimonials section supports:

- Cards.
- Names.
- Role/company text.
- Photo/avatar.
- Load more.
- Inline text editing.
- Inline photo replacement.

---

## Services

Services section supports:

- Cards.
- Icons.
- Optional images.
- Text editing.
- Button text and links.
- Load more.

---

## Pricing section

Pricing cards support:

- Plan title.
- Price.
- Period.
- Description.
- Feature list.
- Button text.
- Button URL.
- Highlighted/recommended plans.

---

## FAQ accordion

FAQ section supports:

- Question/answer items.
- Bootstrap accordion behaviour.
- Editable text.
- SEO-friendly content on page.

---

## Contact section

Contact section supports:

- Google Maps embed.
- Contact details box.
- Phone.
- Email.
- Address.
- Social icons.
- Contact form.
- Modal form from buttons.

---

## CTA section

CTA section supports:

- Title.
- Rich HTML text.
- Button text.
- Modal form trigger.
- hCaptcha support when enabled.

---

## Footer

Footer supports:

- Copyright text.
- Footer menu.
- Social follow links.
- Admin icon login trigger.
- Scroll-to-top button.

---

## Mobile app install / PWA

LPCMS includes install helper routes inspired by mobile app install flows.

Routes:

```text
/?install=android
/?install=apple
/manifest.webmanifest
/service-worker.js
```

Admin App tab controls:

- App name.
- Short name.
- App icon URL.
- Theme color.
- Background color.
- Offline message.
- Android install page text.
- Apple install page text.

PWA notes:

- Installability depends on HTTPS, manifest, service worker, and browser rules.
- iOS installation is manual through Safari Share -> Add to Home Screen.
- Android can show install prompts when the browser allows it.

---

## Cache system

LPCMS includes a simple anonymous HTML cache.

Cache features:

- Enable/disable page cache.
- Cache TTL.
- Auto clear cache after saving JSON.
- Clear cache button.
- Clean old cache files button.
- Cache statistics.
- Cache files stored in `assets/cache/`.

Cache is intended for public anonymous pages. Admin sessions should bypass cache.

---

## Media settings

Media settings include:

- Upload directory management.
- Browser resize max width.
- Browser AVIF quality.
- Browser-side AVIF conversion toggle.
- Server AVIF fallback attempts.
- Safe original fallback when AVIF is unavailable.
- Media directory size scan.
- Cache/media stats.

Supported uploads:

- JPG.
- PNG.
- GIF.
- WebP.
- AVIF.
- HEIC/HEIF where server support exists.

If AVIF conversion is unavailable, normal images still upload.

---

## Optional libraries

Libraries can be connected or disconnected from admin settings.

Typical library toggles:

- Bootstrap.
- Bootstrap Icons.
- AOS animations.
- GLightbox.
- hCaptcha.
- Google Analytics after cookie consent.
- SCSS/custom CSS settings.

Disable unused libraries for better speed.

---

## Cookies and Google Analytics

LPCMS supports cookie consent and delayed analytics loading.

Recommended setup:

1. Add Google Analytics measurement ID.
2. Enable cookie banner.
3. Load analytics only after consent.
4. Link privacy/cookie policy in footer.

---

## Redirects

Redirects are stored in JSON and managed from the admin Redirects tab.

Use redirects for:

- Old URLs.
- Changed blog slugs.
- Changed product slugs.
- Landing campaign URLs.
- Removing `/index.php` from public links.

Redirect fields:

- From path.
- To path/URL.
- HTTP status, usually `301`.
- Enabled/disabled.

---

## `.htaccess` sync

LPCMS can create and synchronize `.htaccess` from admin/server settings.

Root `.htaccess` handles:

- Pretty URLs.
- Routing to `index.php`.
- Blocking direct `data.json` access.
- Directory listing prevention.
- Static asset cache headers.
- Compression rules.
- Security headers.
- Optional force HTTPS.
- Optional www to non-www redirect.

Custom rules should be placed outside the managed block:

```apache
# BEGIN FlatCMS
# LPCMS generated rules
# END FlatCMS
```

`assets/.htaccess` helps block script execution inside uploaded media folders.

---

## Theme settings

Theme settings are stored in JSON and applied dynamically.

Theme controls include:

- Brand color.
- Secondary/accent color.
- Background color.
- Text color.
- Border radius.
- Container/grid class.
- Button style.
- Section spacing.
- Custom CSS.
- Optional SCSS source/settings.

The default visual direction is clean Bootstrap landing page styling with softer fonts, cards, gradients, animations, and a Tabler-inspired admin interface.

---

## Data storage

Main runtime data is stored in:

```text
data.json
```

Data can include:

- Site settings.
- Admin/editor users.
- Header/footer.
- Menus.
- Languages.
- Sections.
- Blog posts.
- Products.
- Product categories.
- Product attributes.
- Product variations.
- Cart/quote settings.
- Forms.
- Submissions.
- SEO.
- Redirects.
- Theme settings.
- Library settings.
- App/PWA settings.
- Cache/media settings.

Back up `data.json` and `assets/` often.

---

## Backup

To back up a site, copy:

```text
data.json
assets/
index.php
.htaccess
```

Most important files:

- `data.json` - all content and settings.
- `assets/` - uploaded images, documents, cache, media.

---

## Security checklist

Before production launch:

- Change `CMS_SECRET`.
- Use HTTPS.
- Confirm `data.json` is blocked from public direct access.
- Keep only trusted users in the admin list.
- Replace default super admin settings if needed.
- Confirm login email delivery.
- Confirm form email delivery.
- Keep file permissions as strict as your host allows.
- Disable directory listing.
- Keep backups.
- Do not allow untrusted users to add arbitrary embeds or HTML.
- Use hCaptcha for public forms.
- Use server/CDN rate limiting when possible.

---

## Performance checklist

For best score:

- Use WebP/AVIF images where possible.
- Resize large images before upload or use LPCMS resize settings.
- Enable static asset caching.
- Enable compression.
- Disable unused libraries.
- Keep homepage product count reasonable.
- Use load more for catalogue and gallery.
- Avoid too many external embeds.
- Use CDN if traffic is high.
- Clear cache after major changes.

---

## Development notes

LPCMS intentionally avoids a build step. React and optional frontend libraries are loaded in the page, and the CMS application logic stays inside `index.php`.

This project is not WooCommerce and does not use WordPress custom post types. The v0.7.0 shop system recreates the main small-shop catalogue behaviours in flat JSON form:

- Products.
- Categories.
- Attributes.
- Variations.
- Discounts.
- Gallery.
- Cart.
- Quote basket.
- Bank transfer/direct debit instructions.
- Order/quote form submission.

For real payment gateways, stock reservation, tax/VAT rules, invoicing, shipping labels, coupons, and multi-user order management, additional development is required.

---

## Release history

### v0.7.4

- Improved product colour attributes.
- Colour/Color filters now render as visual swatch chips.
- Product colour badges now show a swatch instead of plain `colour: Blue` text.
- Product modal variation choices now show swatches when a variation has colour/color attributes.
- Kept SKU, category, size, material, and other non-colour attributes as readable text.

### v0.7.2

- Fixed `shopCartItems is not defined` React crash in the main `App` component.
- Added the missing `shopCartItems` / `setShopCartItems` state initializer from localStorage.
- Kept v0.7.x shop/catalogue, product modal, cart, quote, filters, and load-more functionality.

### v0.7.0

- Upgraded Products into optional Shop/Catalogue mode.
- Added category and variation filters.
- Added fast React/Ajax search by ID/SKU/title/category/attributes/variations.
- Added 12 item catalogue load more flow.
- Added responsive 4/2/1 product grid.
- Added product modal with gallery, variations, stock, discount, cart, quote.
- Added cart for priced products.
- Added quote basket for quote-only products.
- Added direct bank transfer/direct debit settings.
- Updated README with full shop documentation.

### v0.6.2

- Fixed image upload fallback when AVIF conversion is unavailable.
- JPG/PNG/GIF/WebP uploads work even without AVIF support.

### v0.6.1

- Fixed React hook order crash in admin panel after login.

### v0.6.0

- Added PWA/mobile install routes.
- Added app settings.
- Added anonymous page cache.
- Added cache/media maintenance tools.
- Added super admin `/?admin` flow with password plus 5-character email code.
- Added editor user management.

### v0.5.0

- Added rich text editor tools.
- Added inline image replacement.
- Improved form email handling.

### v0.4.0

- Improved Bootstrap/iLanding-style frontend design.
- Improved Tabler-style admin UI.
- Added stats, features, process, pricing, and FAQ sections.

---

## Naming convention

Repository/package naming:

```text
lpcms
lpcms.zip
lpcms-v0.7.4.zip
```

---

## License

Add your preferred license before public release.


## v0.7.4 catalogue filter upgrade

This release improves the product catalogue UI and demo content.

### Compact product filter toolbar

The product section now uses compact dropdown filters instead of wide colour chips on the page. It is inspired by WooCommerce-style filter interfaces that support AJAX filtering, sorting, colour swatches, numeric ranges, categories, and product attributes.

Included catalogue filters:

- fast Ajax-style product search by title, ID, SKU, brand, category, tag, attribute, and variation data
- compact category dropdown
- compact colour dropdown with colour swatches
- compact dropdowns for size, material, license, duration, and any custom product attribute
- price range dropdown with minimum/maximum fields and range controls
- sorting by default order, title, price low-high, and price high-low
- active filter chips with one-click removal
- reset button for all active filters

### Demo products

The package now includes 20 demo products covering simple products, variable products, quote-only products, SKUs, product IDs, categories, brands, tags, colour swatches, sizes, materials, licenses, durations, price ranges, discount badges, stock values, modal descriptions, cart, and quote-basket flows.

Super admin can also use **Products → Import 20 demo products** to restore the complete demo product set.
