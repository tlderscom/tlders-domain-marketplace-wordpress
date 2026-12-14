=== TLDers Domain Marketplace ===
Contributors: tlders
Tags: domains for sale, domain marketplace, make an offer, domain broker, sell domains
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Requires Plugins: tlders-core
Stable tag: 0.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

List and sell domain names: listing pages with buy-now prices and offers, moderated seller submissions and DNS ownership checks.

== Description ==

* **Listings** at `/domains-for-sale/name/`: buy-now price and/or offers above a minimum, an external checkout link (Escrow.com, Dan, Afternic, Sedo…), status, categories, registration year, logo and description.
* **Make an offer:** checks the minimum, saves the offer privately, and emails you, the seller (with the buyer as reply-to) and the buyer.
* **Seller submissions** with `[tlders_submit_domain]`, held as pending until you approve them.
* **Ownership verification** with a DNS TXT token, and a Verified owner badge.
* **Spam protection without CAPTCHAs** (honeypot, signed time-trap, per-visitor limits), and seller contact details are never public.

= TLDers Pro =

Everything above is free and complete. The optional TLDers Pro add-on adds:
* a seller dashboard on the front end, with sign-in by emailed link
* counter-offers and automatic decline below a hidden floor price
* CSV import of listings
* listing statistics: views, offers and offer rate
* commission records for sales

= Your data =

Deleting the plugin keeps listings, offers and settings unless you tick **Delete a TLDers plugin's data when the plugin is deleted** on the TLDers dashboard first.

= External services =

To verify ownership, the domain's TXT records are looked up through Google Public DNS over HTTPS (https://dns.google, privacy: https://developers.google.com/speed/public-dns/privacy). Only the domain name is sent.

== Changelog ==

= 0.2.3 =
* Filter and escape output (WordPress.org plugin review).
* Requires TLDers Core 0.4.0.

= 0.2.2 =
* Deleting the plugin with the data option ticked now removes its categories too.

= 0.2.1 =
* Tested with WordPress 7.1. Code fixes found by Plugin Check.

= 0.2.0 =
* Free vs Pro: Pro feature declarations and hooks for TLDers Pro.
* Requires TLDers Core 0.3.0.

= 0.1.0 =
* First release.
