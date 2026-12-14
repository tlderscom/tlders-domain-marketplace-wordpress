# TLDers Domain Marketplace

Buy, sell and list domain names on your WordPress site: listing pages with buy-now prices and an offer form, seller submissions with moderation, and DNS-based ownership verification.

**Requires:** [TLDers Core](https://github.com/tlderscom/tlders-core-wordpress) **0.4.0 or newer**.
**Requirements:** WordPress 6.5+, PHP 8.0+.

## Features
- **Domains for Sale** under the TLDers menu. Each listing has its own page at `/domains-for-sale/domain-name/` with:
  - a buy-now price and/or offers above a minimum
  - an external checkout link (Escrow.com, Dan, Afternic, Sedo…)
  - available, pending or sold status, categories, registration year, a logo and a description
- **Make an offer:** the form on each listing checks the minimum offer and saves the offer as a private record.
  - **Who gets emailed:** you and the seller (with the buyer as reply-to), plus a confirmation to the buyer.
  - **Managing offers:** offers are listed under **TLDers → Domain Offers** and on each listing's edit screen, with statuses new, countered, accepted and declined.
- **Seller submissions:** with `[tlders_submit_domain]`, sellers list their own domains. Submissions are saved as *pending* until you approve them, and duplicates are refused.
- **Ownership verification:** each listing gets a `tlders-verify=…` token. When the seller adds it as a DNS TXT record, one click shows a **Verified owner** badge.
- **Spam protection without CAPTCHAs**, so it works on cached pages: a hidden honeypot field, a signed time-trap that rejects instant bot posts and forged tokens, and per-visitor limits. Names are cleaned before they go into email headers.
- **Privacy:** seller name, email and verification tokens are never exposed publicly or in the REST API. Offers are not available over REST at all.

## Shortcodes
| Example | Shows |
|---|---|
| `[tlders_marketplace]` | All available domains, with search, category filter and sort (newest, price, shortest) |
| `[tlders_marketplace category="brandable" orderby="price" limit="12"]` | Filtered list |
| `[tlders_marketplace show_sold="yes"]` | Include sold domains (with a Sold badge) |
| `[tlders_submit_domain]` | The seller submission form |

## Free and Pro
Everything above is free and complete. [TLDers Pro](https://tlders.com/) adds:
- **Seller dashboard:** `[tlders_seller_dashboard]`.
- **Counter-offers** and auto-decline.
- **CSV import** of listings.
- **Listing statistics.**
- **Commission records.**

**Hooks** (version 0.2.0):
- `tlders_marketplace_listing_box`, `tlders_marketplace_listing_saved`, `tlders_marketplace_offer_box` and `tlders_marketplace_offer_saved` extend the editors.
- `tlders_marketplace_dashboard_html` renders the seller dashboard.

## Your data
Deleting the plugin keeps listings and offers unless **Delete a TLDers plugin's data when the plugin is deleted** is ticked on the TLDers dashboard. See `uninstall.php`.

## Install
Copy this folder to `wp-content/plugins/tlders-domain-marketplace/` (the folder must be named `tlders-domain-marketplace`), or zip it and upload it in **Plugins → Add New → Upload**. Then activate it.
