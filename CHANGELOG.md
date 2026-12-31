# Changelog

## Unreleased

### Changed
- Updated Craft Commerce API usage to avoid deprecated calls.

### Fixed
- Fixed code that’s deprecated in PHP 8.4 and later.

## 3.3.0 - 2026-12-28

### Added
- Added the ability to use an item’s options as a unique identifier in Feed Me feeds, so the same element can be imported more than once with different options.
- Added an error to the Feed Me log when a list is imported without an owner.

### Changed
- Improved the performance of loading list items for users, and for older items saved without a site.
- Improved the performance of the Items and Owner columns when viewing lists in the control panel.
- Improved the performance of finding a list by its reference on sites with many lists.
- Improved the performance of adding individual items from a large list to the cart.
- Improved the performance of purging inactive lists on sites with many customer lists.
- Improved the performance of GraphQL item queries for elements that have been saved many times.
- The Shortlist migration page now says that custom field values aren’t migrated.
- Updated Plugin Kit to 2.6.2 and the frontend build toolchain to Vite 8.4.6.

### Fixed
- Fixed add and toggle links not working for elements on a site in a sub-folder, when `omitScriptNameInUrls` is enabled. Add, toggle and remove links now run on the current site, so a relative `redirect` shouldn’t include the site’s sub-folder.
- Fixed the add to cart link for a list using the primary site’s cart when used on another site in a sub-folder.
- Fixed adding a list to the cart losing quantity when the list has the same product more than once and it’s already in the cart.
- Fixed adding a list to the cart showing an error page when the list doesn’t exist, such as when the visitor hasn’t saved anything yet.
- Fixed products going missing from the cart when adding from a list at the same time as another cart request, on sites that store sessions in the database.
- Fixed an error when adding a list to the cart if it has a product that isn’t available on the current site.
- Fixed relation, Matrix, Addresses, Country, JSON and Content Block fields not adding their values properly when populating line item options from list or item fields.
- Fixed logging in with `mergeLastListOnLogin` enabled removing list items that have unsaved changes in the control panel.
- Fixed logging in with `mergeLastListOnLogin` enabled keeping an older copy of an item instead of the one updated last.
- Fixed lists being purged as inactive shortly after their title, status or custom fields were updated.
- Fixed an error on the Lists page and during garbage collection when a purge duration is set to zero. Zero now means those lists are never purged.
- Fixed resaving items, such as with the `resave/wishlist-items` command, stopping their lists from being purged as inactive.
- Fixed the control panel Lists page showing out-of-date lists after inactive lists are purged, or after a guest’s lists are moved or merged when they log in.
- Fixed items being saved twice, or a second list being created, when a logged-in user’s requests overlap on sites that store sessions in the database.
- Fixed the items table on a list’s edit page only showing the first 100 items, and not having bulk actions or an export option.
- Fixed the items table on a list’s edit page showing items from other lists when filtered by ID.
- Fixed an item losing its element when it was saved in the control panel and its element type was no longer supported, or its element couldn’t be found.
- Fixed saving unsaved changes to a list or item in the control panel slideout undoing newer changes, such as the list’s owner or the item’s options.
- Fixed the edit link in an item’s control panel slideout opening its unsaved draft, so saving or deleting there didn’t change the item.
- Fixed items added in the control panel being saved for the primary site when their element was chosen from another site.
- Fixed “Save as a new item” in the control panel not copying the item’s options, element site and some nested entries.
- Fixed the list and item edit pages breaking when a custom field uses the handle `type`, `user` or `element`.
- Fixed item options in the control panel showing accented characters, emoji and slashes as escape codes.
- Fixed disabled lists missing from the user’s Wishlist tab in the control panel.
- Fixed searches finding an item by its previous element’s title after its element was changed in the control panel.
- Fixed saving a list type that has been deleted, which could remove the default list type and stop project config changes from applying.
- Fixed the “List type saved.” message not showing after saving a list type.
- Fixed an error when deploying project config changes where a list type takes the handle of another list type that’s renamed or deleted in the same deployment.
- Fixed list share emails not using the HTML Email Template from Craft’s email settings when `templateEmail` isn’t set. If your site has its own template, share emails will now look different.
- Fixed list share emails having broken links and stray backslashes when the system message contains HTML, and missing the values of relation, Checkboxes, Multi-select, Dropdown, Radio Buttons and Money fields.
- Fixed sharing a list by email showing a success message when the email couldn’t be sent, or when an event listener cancelled it.
- Fixed sharing a list by email not accepting email addresses with a non-ASCII domain.
- Fixed PDFs attached to share emails being left in Craft’s temp folder.
- Fixed resized images missing from list PDFs the first time they’re used.
- Fixed large PDFs failing with a “too many requests” error when the cache can’t store them.
- Fixed dates and numbers in downloaded list PDFs using another language’s format, when something else had formatted one earlier in the request. Dates and numbers in the PDF’s filename now always use the format of the site the link is opened on.
- Fixed `craft.wishlist.getUserList()` causing an error when passed query params such as `orderBy` or `with` and the visitor has no matching list.
- Fixed `list.hasItem()` and `item.inList()` returning `true` for every item when the list hasn’t been saved yet.
- Fixed `list.hasItem()` and `item.inList()` matching unrelated items when the item’s element has been permanently deleted.
- Fixed the deprecated `craft.wishlist.item()` returning other users’ items when it isn’t given a list ID.
- Fixed the `craft.wishlist.item()` deprecation warning recommending `craft.wishlist.items(params)`, which doesn’t accept params.
- Fixed item queries repeating or skipping items across pages when items were saved at the same time.
- Fixed eager-loading `items` on lists not returning the newest items first.
- Fixed the `title` parameter being ignored by item queries and the `wishlistItems` GraphQL query. It now matches the linked element’s title.
- Fixed an SQL error when calling `exists()` on an item query sorted by `title`.
- Fixed GraphQL errors for Date, Checkboxes and Multi-select fields when querying lists or items whose list type doesn’t have the field.
- Fixed GraphQL queries for lists and items returning errors when the `gqlTypePrefix` config setting is set.
- Fixed front-end forms that post to a Wishlist action URL without a `redirect` running the action a second time and showing an error after it succeeded.
- Fixed failed actions being reported as successful in Sprig components that use POST requests.
- Fixed the remove link for an item that’s already been removed showing a 404 page, instead of returning to the page with a message.
- Fixed custom field values being ignored when creating or updating a list from a link.
- Fixed removing an item that was saved with options failing when the options aren’t included in the request.
- Fixed an empty list being left behind when adding or toggling an item with `newList` fails.
- Fixed an error when adding, removing or toggling items if the list has a custom field value that’s no longer valid, such as a removed dropdown option.
- Fixed JSON fields on items being saved as text, and gaining extra escaping each time the item is saved in the control panel.
- Fixed an error when saving an item with emoji in its options, for databases that don’t support four-byte characters.
- Fixed an error when duplicating a list from the front end if an event listener prevents the list or one of its items from being saved.
- Fixed clearing a list saying it worked when an event listener prevented some items from being deleted.
- Fixed list items losing their entry when a site is deleted and its content is transferred to another site.
- Fixed list items losing their asset when it’s replaced by moving another file with the same name into its folder and choosing “Replace it”.
- Fixed the `action` value in JSON responses being incorrect when adding, toggling or removing items, or creating a list.
- Fixed the Wishlist Usage widget counting unsaved control panel changes to lists and items as extra lists and saved items.
- Fixed the Most Saved Items widget and `craft.wishlist.mostSaved()` leaving out or undercounting elements with items saved in the control panel before 3.2.0, or from Matrix blocks before Craft 5.
- Fixed elements in the Most Saved Items widget not linking to their edit pages.
- Fixed `since` dates passed to `craft.wishlist.mostSaved()` and `craft.wishlist.saveCount()` being read as UTC instead of the site’s time zone.
- Fixed Feed Me feeds being unable to create lists and items when their target site isn’t the primary site.
- Fixed an error when a Feed Me feed for items used a custom field as a unique identifier.
- Fixed Feed Me list feeds failing or saving a blank title when a row has no title. The list type’s name is now used.
- Fixed Feed Me feeds not finding elements, lists and users when the value to match starts with “and” or “or”.
- Fixed an error when mapping a Feed Me feed after a custom field in the list type’s field layout has been deleted.
- Fixed an error when mapping a Feed Me feed for lists with Feed Me 6.6.1 or earlier, including on Craft 5.0 to 5.5.
- Fixed items created in a console request, such as by a Feed Me import, not being searchable by title.
- Fixed lists migrated from Shortlist on Craft 5 losing their title. Lists that have already been migrated are corrected when updating.
- Fixed items migrated from Shortlist losing the date they were added.
- Fixed the Upvote migration skipping votes for elements that aren’t on the primary site.
- Fixed the Upvote migration failing for users with keyed votes.

## 3.2.0 - 2026-12-19

### Added
- Added the Wishlist Usage and Most Saved Items dashboard widgets, showing how many people use lists and which items are saved most often. See the [docs](https://verbb.io/craft-plugins/wishlist/docs/v3/feature-tour/popular-items). ([#172](https://github.com/verbb/wishlist/issues/172))
- Added a Wishlist Saves count to the sidebar of element edit pages, showing how many lists the element is saved to. ([#172](https://github.com/verbb/wishlist/issues/172))
- Added `craft.wishlist.mostSaved()` and `craft.wishlist.saveCount()` for showing popular items on the front end. See the [docs](https://verbb.io/craft-plugins/wishlist/docs/v3/template-guides/showing-popular-items). ([#172](https://github.com/verbb/wishlist/issues/172))

### Changed
- Improved the performance of checking elements against an empty list.
- Improved the performance of pages that list many wishlist items.
- Improved the performance of list and item tables in the control panel.
- Improved the performance of finding a visitor’s lists on sites with many lists.
- Improved the performance of `craft.wishlist.getInUserLists()` when checking many elements.
- Improved the performance of purging inactive lists.

### Fixed
- Fixed a missing permission check on the Lists page.
- Fixed an error on every request when using Craft 5.0.
- Fixed list type permissions not being converted to UIDs when updating from Wishlist 2.0.4 or earlier.
- Fixed items added or edited in the control panel not storing their element type and site, which broke the list’s Items table and stopped the front end recognising those items. Items saved before this fix are corrected the next time they’re saved.
- Fixed the `trashedElement` item query param causing a fatal error when called as a method.
- Fixed item queries with a limit, offset or pagination returning too few items when an item’s linked element is in the trash.
- Fixed an unknown `listType` handle causing an error when adding, removing or toggling items, instead of returning an “Invalid list type” error.
- Fixed updating an item’s fields from the front end clearing its options.
- Fixed `item.getRemoveUrl()` failing to remove items that aren’t in the visitor’s default list.
- Fixed clearing a list leaving behind items whose linked element was in the trash, which reappeared when the element was restored.
- Fixed `craft.wishlist.getUserList()` not finding the current visitor’s list by `id` when it isn’t of the default list type, and returning an unsaved list with the requested ID when no list matched.
- Fixed the `wishlist/items/cleanup-orphaned-items` command skipping rows when there were more than 200 to remove, and leaving element and search index rows behind for items whose linked element was deleted.
- Fixed editing a list in the control panel slideout changing its share reference and leaving copies of its items behind.
- Fixed logging in with `mergeLastListOnLogin` enabled removing list items saved for the same element on another site.
- Fixed an error when applying project config that changes the default list type on environments where admin changes aren’t allowed.
- Fixed items migrated from Upvote or Shortlist not being recognised as being in a list.
- Fixed deleting a list type or permanently deleting a list leaving its items behind in the database.
- Fixed items migrated from Shortlist being deleted by garbage collection.
- Fixed the Lists index not showing a New list button once any list exists.
- Fixed disabled items disappearing from their list’s edit page and the user’s Wishlist tab in the control panel.
- Fixed front-end forms that post to a Wishlist action URL showing a 404 page instead of returning to the page when the action fails.
- Fixed GraphQL list and item types only including custom fields from one list type’s field layouts.
- Fixed deleting a list from its edit page in the control panel failing for users who don’t own the list.
- Fixed lists belonging to a deleted user showing “Guest” as their owner in the control panel. They now show “Deleted user”.
- Fixed adding a disabled list to the cart, sharing it by email or duplicating it failing with a “No list exists” error.
- Fixed adding a list to the cart with `clearList` or `removeFromList` removing items from the list that Commerce didn’t add to the cart, such as products that are no longer available. Those items now stay in the list.
- Fixed new lists of a non-default list type taking the default list type’s name as their title.
- Fixed an error when viewing lists in the control panel that contain items from a disabled or removed plugin, such as Commerce.
- Fixed an SQL error when sorting items by `title`.
- Fixed the deprecated `craft.wishlist.item()` causing an error when passed a list type handle.
- Fixed eager-loading `element` on items returning the linked element in the primary site, instead of the site it was added from.
- Fixed the `purgeEmptyListsOnly` and `purgeEmptyGuestListsOnly` settings not purging lists whose items had all been removed.
- Fixed a database error when creating a list with a list type that doesn’t exist.
- Fixed “Save as a new list” ignoring unsaved changes in the control panel.

## 3.1.0 - 2026-12-11

### Added
- Added [Feed Me](https://plugins.craftcms.com/feed-me) support for importing lists and items, including matching items to their list by reference or owner. See the [docs](https://verbb.io/craft-plugins/wishlist/docs/v3/integrations/feed-me). ([#165](https://github.com/verbb/wishlist/issues/165))

## 3.0.29 - 2026-11-24

### Added
- Added a first-run screen to the Lists index, shown until the first list exists, with a New list button and a link to the template guide for adding Wishlist buttons.

### Changed
- A list with no items now shows a “No items yet” empty state with its Add item button, instead of “No items in this list.”

### Fixed
- Fixed the Add item button on a new list leading to a missing page.
- Fixed the Lists index missing its breadcrumbs.
- Fixed inactive lists not being purged when opening Lists from the control panel navigation.
- Fixed the Lists page title and the List Items heading using another plugin’s translation category.

## 3.0.28 - 2026-11-05

### Fixed
- Fixed share list emails leaving out the sender’s name.
- Fixed the Enabled setting on the control panel item edit page not being saved.

## 3.0.27 - 2026-11-01

### Fixed
- Fixed users with the “Manage list types” permission being unable to save list types.
- Fixed `beforeRenderPdf` event handlers being unable to change the PDF template.
- Fixed deleting a list in the control panel not returning a JSON response for JSON requests.

## 3.0.26 - 2026-10-22

### Changed
- Updated the frontend build toolchain to Vite 8.3.4.

### Fixed
- Fixed an error when creating or restoring a guest session with the default cookie expiry.

## 3.0.25 - 2026-10-17

### Fixed
- Fixed a plugin class reference that could fail on case-sensitive filesystems.

## 3.0.24 - 2026-10-15

### Changed
- GraphQL items now return `null` for linked-element metadata unavailable to the schema. Queries filtering or sorting by that metadata omit unavailable items; unfiltered queries retain them.
- Updated Craft API usage to avoid deprecated calls.

### Fixed
- Fixed a medium-severity information disclosure vulnerability.
- Fixed three low-severity information disclosure vulnerabilities.

## 3.0.23 - 2026-10-07

### Changed
- Require Verbb Base 3.0.20 or later so shared control-panel layouts use the current asset bundle namespace. ([verbb-base#3](https://github.com/verbb/verbb-base/issues/3))

### Fixed
- Fixed an SQL error when purging inactive lists with the empty-lists-only setting enabled. ([#169](https://github.com/verbb/wishlist/issues/169))

## 3.0.22 - 2026-10-05

### Added
- Added a setting for requiring POST requests for front-end list and item actions.
- Added settings for controlling which linked elements can be added from front-end requests.

### Changed
- Updated the required version of `verbb/base` to 3.0.19.
- Replaced the CodeKit JavaScript build with Vite and moved web assets to `src/web`.

### Fixed
- Fixed a high-severity information disclosure vulnerability.
- Fixed a medium-severity control panel authorization vulnerability.
- Fixed a medium-severity email content injection vulnerability.
- Fixed a medium-severity email abuse vulnerability.
- Fixed multiple medium-severity uncontrolled resource consumption vulnerabilities.
- Fixed a medium-severity denial-of-service vulnerability.
- Fixed a medium-severity information disclosure vulnerability.
- Fixed a low-severity cross-site request forgery vulnerability.
- Fixed a low-severity control panel information disclosure vulnerability.
- Fixed a low-severity disabled-list authorization bypass.
- Fixed a low-severity guest ownership credential disclosure vulnerability.
- Fixed default list share emails failing to render.

### Deprecated
- Deprecated GET requests for front-end list and item actions. These requests will be rejected in Wishlist 4.

## 3.0.21 - 2026-09-30

### Changed
- List reference and guest session ID queries now require exact values, and guest session IDs are no longer available through GraphQL or serialized element responses.
- Route plugin settings through the plugin’s authorized settings controller. ([GHSA-9g3h-8q45-f4c3](https://github.com/verbb/wishlist/security/advisories/GHSA-9g3h-8q45-f4c3))

### Fixed
- Fixed moderate-severity information disclosure and authorization vulnerabilities affecting shared lists and guest ownership.
- Fixed ownership and item-binding checks for list management and shared add-to-cart requests.
- Fixed share-by-email requests accepting unsupported Craft user properties. ([GHSA-wcrw-m9jm-8982](https://github.com/verbb/wishlist/security/advisories/GHSA-wcrw-m9jm-8982))

## 3.0.20 - 2026-09-23

### Changed
- Render wishlist email subjects and bodies in Twig sandbox.

## 3.0.19 - 2026-09-20

### Fixed
- Fix submitting Shortlist and Upvote migrations after settings layout changes.

## 3.0.18 - 2026-09-14

### Changed
- Align documentation filenames with page titles and update internal links.
- Updated documentation for clearer, more consistent guidance.

## 3.0.17 - 2026-09-13

### Changed
- Normalize plugin settings.

## 3.0.16 - 2026-08-20

### Added
- Add support for `dompdf/dompdf` v3.

## 3.0.15 - 2026-06-27

### Added
- Add `dompdf/dompdf:^3.0` support for PHP 8.5 compatibility.
- Add the ability to set `listFields` when adding, toggling, or removing list items.

## 3.0.14 - 2026-04-30

### Added
- Add `defaultCpItemElementType` plugin setting for default CP wishlist item element type.
- Add `showSiteMenu` on wishlist item element selector (multi-site).
- Add user permission to manage other users’ lists.

### Fixed
- Fix guest wishlist 403s by syncing `Wishlist:sessionId` cookie into the PHP session when restoring from cookie.

## 3.0.13 - 2026-04-11

### Fixed
- Fix `newList` parameter for some actions, so a single request creates one list when adding multiple items.

## 3.0.12 - 2026-01-23

### Fixed
- Fix an error rendering Markdown for emails.
- Fix bug when using custom email templates.

## 3.0.11 - 2026-01-13

### Fixed
- Fix table columns and sorting for Wishlist items in the control panel.
- Fix an error when trying to render email templates for lists.

## 3.0.10 - 2025-11-06

### Added
- Add the ability to set `listEnabled` when adding new list items.
- Add the ability to set `listTitle` when adding new list items.

### Fixed
- Fix querying list items returning items from deleted lists.

## 3.0.9 - 2025-09-12

### Added
- Add list-owner enforcement for managing list items from the front-end.

## 3.0.8 - 2025-07-18

### Added
- Add “Add to Cart” action events.

### Changed
- Update English translations.

## 3.0.7 - 2025-05-01

### Changed
- Update GraphQL resolvers to use `ElementCollection` correctly.

### Fixed
- Fix PDF handling for Craft Cloud.
- Fix typo when generating an error when rendering a PDF template
- Fix an error where wishlist items on Matrix blocks in Craft 4 were throwing an error.
- Fix a Wishlist 3 migration error where custom fields on items weren’t being migrated properly.
- Fix normalization of bulk or multi-actions for items (like adding multiple items to a nominated `listId`).

## 3.0.6 - 2025-03-04

### Fixed
- Fix Wishlist items not working correctly for contentless elements like Matrix blocks.

## 3.0.5 - 2025-02-03

### Fixed
- Fix an error when adding wishlist items to a cart.

## 3.0.4 - 2024-10-20

### Changed
- Improve `list.getItem()` performance when not providing additional query params to filter by.

## 3.0.3 - 2024-09-14

### Fixed
- Fix unnecessary duplicates when purging lists.
- Fix an inconsistency when purging empty lists, where items still exist, but no longer relate to an element.

## 3.0.2 - 2024-09-07

### Fixed
- Fix Wishlist summary not appearing in user profile in the control panel.
- Fix adding an item as a duplicate not working correctly.

## 3.0.1 - 2024-07-21

### Added
- Add `listTypeHandle` as a query param for fetching items.
- Add Craft Teams support for permissions.

### Changed
- Update English translations.
- Clearing a list after adding to the cart is only allowed if the list is the owners.

### Fixed
- Fix an error when checking if an item is in a list.
- Fix an error when editing lists on the front-end for logged-in users.
- Fix an error for guests creating lists from the front-end.
- Fix an error when creating new items without a linked element.
- Fix list permissions enforcement for adding items to a cart from another users list.

## 3.0.0 - 2024-05-18

> {warning} This is a major version with some breaking changes. Be sure to read our [Upgrading from v2](https://verbb.io/craft-plugins/wishlist/docs/get-started/upgrading-from-v2) guide.

### Added
- Add the ability to create a list when adding or toggling an item in one request.
- Add `newList` parameter when managing items, to force-create a new list, even if one for the chosen type exists (and add the items to that list).
- Add `craft.wishlist.getUserList(params)` to quickly get the current users list. Using `params` allows you to specify other list types, and more.
- Add `list.addItemUrl(element, params)` `list.toggleItemUrl(element, params)` `list.removeItemUrl(element, params)`.
- Add `craft.wishlist.addItemUrl(element, params)` `craft.wishlist.toggleItemUrl(element, params)` `craft.wishlist.removeItemUrl(element, params)`.
- Add support to update multiple items at once.
- Add bulk list actions for add/remove/toggle/update, to perform tasks on multiple lists at once.
- Add the ability to change the owner user for a list in the control panel.
- Add the ability to duplicate a list from the front-end.
- Add `List::isEmpty()` to check if there are any items in the list.
- Add `List::getItem(element, params)` to get a specific item, based on a given element and any additional query params.
- Add `List::hasItem(item)` to check if a list has a specific item.
- Add support for `Item::getInList(list)` to pass in a specific list to check.
- Add the ability to attach a PDF to the share email.
- Improve item query performance.
- Add `item.element` eager-loading.
- Add `list.items` eager-loading.
- Add `trashedElement` element query param for items.
- Add the ability to populate cart line item options from list or item custom fields.
- Add ability to set a custom email template when sharing a list.
- Add support for items to pick any element type when editing via the control panel.
- Add `Items:: EVENT_MODIFY_SUPPORTED_ELEMENT_TYPES` event.
- Update List Type custom fields to support UI elements and other field layout changes.

### Changed
- Now requires PHP `8.2.0+`.
- Now requires Craft `5.0.0+`.
- All URL-based actions now have their query parameters encoded to prevent tampering with.
- `craft.wishlist.getInUserLists()` now accepts an element as its parameter, not just an elementId.
- Change `listTypeHandle` parameter for managing items to `listType`.
- Item queries by default now don’t return items where the linked element has been trashed or deleted.
- PDFs now support using the current site’s locale language and formatting.

### Fixed
- Fix duplicating lists (via “Save as a new list”) not working.

### Removed
- Remove `listTypeId` parameter for managing items. Use `listType` instead.
- Remove `listTypeHandle` parameter for managing items. Use `listType` instead.
- Remove `\verbb\wishlist\services\Items::getItemsForList()`.
- Remove `\verbb\wishlist\services\Lists::getList()`.
- Remove `forceSave` parameter on `craft.wishlist.lists()`. Lists are now created when items are added, rather than when calling this tag.

### Deprecated
- Deprecated `craft.wishlist.item()`. Use `craft.wishlist.items(params)` to find items, or `craft.wishlist.addItemUrl/toggleItemUrl/removeItemUrl` to manage items.

## 2.0.20 - 2026-08-20

### Added
- Add support for `dompdf/dompdf` v3.

## 2.0.19 - 2026-04-29

### Added
- Add user permission to manage other users’ lists.

## 2.0.18 - 2025-11-06

### Fixed
- Fix querying list items returning items from deleted lists.

## 2.0.17 - 2025-09-12

### Added
- Add list-owner enforcement for managing list items from the front-end.

## 2.0.16 - 2025-07-18

### Changed
- Update English translations.

## 2.0.15 - 2025-05-01

### Fixed
- Fix PDF handling for Craft Cloud.

## 2.0.14 - 2025-03-04

### Fixed
- Fix Wishlist items not working correctly for contentless elements like Matrix blocks.

## 2.0.13 - 2024-09-14

### Fixed
- Fix unnecessary duplicates when purging lists.
- Fix an inconsistency when purging empty lists, where items still exist, but no longer relate to an element.

## 2.0.12 - 2024-07-21

### Fixed
- Fix an error when editing lists on the front-end for logged-in users.

## 2.0.11 - 2024-06-18

### Changed
- Update English translations.
- Clearing a list after adding to the cart is only allowed if the list is the owners.

### Fixed
- Fix an error for guests creating lists from the front-end.
- Fix list permissions enforcement for adding items to a cart from another users list.

## 2.0.10 - 2024-05-18

### Changed
- Update English translations.

### Fixed
- Enforce permissions for lists when managing via the front-end.

## 2.0.9 - 2024-03-04

### Added
- Add `currentSite` as a variable when rendering a PDF.
- Add the ability to order list items by their linked-to element’s title with `orderBy(‘elementTitle asc’)`.

### Changed
- Bump `dompdf/dompdf` requirement to `2.0.4`.

### Fixed
- Fix order of operations when uninstalling the plugin.

## 2.0.8 - 2024-01-30

### Changed
- PDFs now support using the current site’s locale language and formatting.

### Fixed
- Fix being unable to delete a disabled list.

## 2.0.7 - 2023-10-25

### Fixed
- Implement `Element::trackChanges()` for Blitz compatibility.

## 2.0.6 - 2023-07-11

### Added
- Add `reference` to the List element index columns.

### Fixed
- Fix when duplicating a list, a new reference wasn’t generated.

## 2.0.5 - 2023-05-27

### Added
- Add empty linked element checks to `wishlist/items/cleanup-orphaned-items`

### Changed
- Only admins are now allowed to access plugin settings

### Fixed
- Fix Wishlist list type permissions not using UIDs.
- Fix being unable to customise item element index columns in the control panel, when editing a list.

## 2.0.4 - 2022-12-18

### Added
- Added support for item options to be updated when managing items. (thanks @bymayo).
- Add cross-site item management.
- Add support for `siteId` for `craft.wishlist.item`.

### Changed
- Update `element` GraphQL description.

### Fixed
- Fixed PHP errors that could occur when executing GraphQL queries.

## 2.0.3 - 2022-10-23

### Added
- Add batch processing for purge list/items commands.

## 2.0.2 - 2022-09-25

### Fixed
- Fix an error when running Craft's Garbage Collection. (thanks @olivierbon).
- Fix an error when viewing list owners in the control panel.

## 2.0.1 - 2022-09-17

### Fixed
- Fix an error when deleting a list type.
- Fix multiple list types able to be set as the default.
- Fix an error running `resave` console commands.

## 2.0.0 - 2022-07-20

### Added
- Add missing translations.
- Add resave console command for elements.
- Add checks for registering events for performance.
- Memoize all services for performance.
- Rename base plugin methods.
- Add `archiveTableIfExists()` to install migration.

### Changed
- Now requires PHP `8.0.2+`.
- Now requires Craft `4.0.0+`.
- Now supports `dompdf/dompdf:^2.0`.
- `pdfAllowRemoteImages` is now `true` by default.

### Fixed
- Fix an error when uninstalling.
- Fix `project-config/rebuild` support.

### Removed
- Remove deprecated `item` and `notice` from Ajax responses.

## 1.4.17 - 2022-12-18

### Added
- Added support for item options to be updated when managing items. (thanks @bymayo).

## 1.4.16 - 2022-12-07

### Added
- Add cross-site item management.
- Add support for `siteId` for `craft.wishlist.item`.

## 1.4.15 - 2022-10-23

### Added
- Add batch processing for purge list/items commands.

## 1.4.14 - 2022-08-09

### Added
- Add `wishlist/items/cleanup-orphaned-items`.
- Show list owners with status and thumbnail in list element index view. (thanks @martyspain).

### Fixed
- Fix items not being removed when pruning lists.

## 1.4.13 - 2022-07-27

### Added
- Add missing English translations.

### Fixed
- Fix an error when trying to update list items.

## 1.4.12 - 2022-03-15

### Changed
- Now requires Craft 3.6.0+.

### Fixed
- Fix GraphQL generator issues in some cases (Gatsby).
- Fix when purging lists, not taking into account timezone and comparing UTC dates correctly.
- Fix an error when generating PDFs and custom fonts, where the temporary folder isn’t writable (or created).

## 1.4.11 - 2021-09-07

### Fixed
- Fix wishlist item title not being set when saving items through ajax requests.
- Fix `craft.wishlist.getInUserLists()` not implemented properly.

## 1.4.10 - 2021-07-20

### Fixed
- Fix `consolidateListsToUser` only working for default list types.
- Fix lack of table prefix for `mergeLastListOnLogin` handling.

## 1.4.9 - 2021-06-04

### Fixed
- Fix issue where trying to remove or toggle a wishlist item with the `options` param could have no effect. (thanks @benface).
- Fix `mergeLastListOnLogin` not respecting `allowDuplicates` by allowing duplicates during merging of guest and user lists.
- Add `craft.wishlist.getInUserLists()`.

## 1.4.8 - 2021-05-08

### Added
- Add the ability to match existing wishlist items by `itemId` and `options` when trying to remove or toggle a wishlist item in a list.
- Allow custom fields and options to be added when toggling a wishlist item.

## 1.4.7 - 2021-04-21

### Added
- Add notes for list/items when they have no custom fields in the control panel.

### Fixed
- Fix an error with Commerce 3.3+ and DomPDF version collision.
- Fix an error when creating a new list item in the control panel.

## 1.4.6 - 2021-04-02

### Fixed
- Fix `mergeLastListOnLogin` not correctly merging lists when logging in a user.

## 1.4.5 - 2021-03-04

### Changed
- Update `mergeLastListOnLogin` to only merge lists of the same type if they have the same title.

### Fixed
- Fix default list type not saving to project config when first installing the plugin.

## 1.4.4 - 2021-01-24

### Added
- Add `updateItemSearchIndexes` config setting to control updating search indexes for Wishlist items.
- Add `updateListSearchIndexes` config setting to control updating search indexes for Wishlist Lists.

### Changed
- Improve item and list database query performance.

### Fixed
- Fix `craft.wishlist.item` forcing the creation of a new list, when it shouldn’t.
- Fix incorrectly showing list items in other users’ lists.

## 1.4.3 - 2020-12-22

### Fixed
- Fix `lists/add-to-cart` not supporting custom error/success messages.
- Fix `lists/share-by-email` not supporting custom error/success messages.
- Fix user wishlist’s always showing the currently logged-in user, when editing a user in the control panel.

## 1.4.2 - 2020-12-16

### Added
- When performing any list or item actions from the front end, a flash error/notice is now available with the result. Use `craft.app.session.getFlash('notice')` to output this message when using the `url()` methods or using a `<form>` POST submit.
- When submitting a form for managing items, you can see a `successMessage` or `failMessage` to modify the flash message returned. This is not available when using the `url()` methods. Be sure to hash the message: `<input type="hidden" name="successMessage" value="{{ 'Override Message' | hash }}">`.

## 1.4.1 - 2020-12-07

### Changed
- Wishlist queries via GraphQL are now no longer automatically included in the public schema.

## 1.4.0 - 2020-11-10

> {warning} Please note the change in behaviour for `craft.wishlist.item()` has meant that you cannot rely on lists being auto-created anymore on page-load. Ensure anywhere you call `{% set list = craft.wishlist.lists().one() %}` you check `{% if list %}` before doing anything on the list. Ensure your templates work correctly.

### Added
- Add params to `addUrl()`, `removeUrl()` and `toggleUrl()` to make it easier to create URLs.
- Add listType handle to `craft.wishlist.item()`.
- Add `listTypeId` query param to Item queries.

### Changed
- `craft.wishlist.item()` no longer automatically creates new lists when the page is loaded, preventing lots of lists being created for guests. Previously as soon as the page loaded with this call, a list would be created for users, meaning lists could get out of control easily. Be sure to double check your templates.

## 1.3.1 - 2020-10-06

### Fixed
- Fix `optionsSignature` error when updating.

## 1.3.0 - 2020-10-04

### Added
- Guest lists are now (finally) persistent! Using cookies, even when the user closes their browser, their lists are retained for their next visit.
- Add migration for [Shortlist](https://github.com/TopShelfCraft/Shortlist) plugin for Craft 2.
- Add migration for [Upvote](https://plugins.craftcms.com/upvote) plugin.
- Add PDF template handling, to provide an easy way to generate PDF's of your lists and their content. See [docs](https://verbb.io/craft-plugins/wishlist/docs/template-guides/pdf-template).
- Add Item Options, allowing you to save additional, arbitrary content on items. See [docs](https://verbb.io/craft-plugins/wishlist/docs/template-guides/managing-items#item-options).
- Add all available config settings to be able to be managed in the control panel.
- Add support for Craft 3.5+ field layouts.
- Add support for multiple tabs for lists.
- Add support for multiple tabs for list items.
- Add support to customise the item element table columns when editing a list.
- Add new tab to user’s account, for all wishlists and items they may own.
- Add `cookieExpiry` config setting.
- Add `showListInfoTab` config setting.
- Add `pdfFilenameFormat` config setting.
- Add `pdfPath` config setting.
- Add `pdfAllowRemoteImages` config setting.
- Add `pdfPaperSize` config setting.
- Add `pdfPaperOrientation` config setting.

### Changed
- Now requires Craft 3.5+.

## 1.2.21 - 2020-10-03

### Added
- Add `craft.wishlist.plugin` Twig variable, allowing access to plugin services.
- Add `lists/update-items` controller action, to enable bulk-updating on list items, similar to a cart.
- Add BCC and CC email options when sharing a list by email.

## 1.2.20 - 2020-09-26

### Added
- Add `fields` to share-lists controller action. Allowing additional content to be used in email notifications

## 1.2.19 - 2020-09-18

### Added
- Add ability to remove items from a list when adding to cart.

### Changed
- Allow `add-to-cart` and `share-by-email` endpoints for lists to be accessed anonymously.
- Change add-to-cart behaviour so that it only adds supplied purchasables to the cart - if provided.

## 1.2.18 - 2020-09-03

### Changed
- The `update` list action can now be accessed anonymously. (thanks @BrandonJamesBorders).

## 1.2.17 - 2020-08-21

### Fixed
- Fix type check error when trying to determine list owner.

## 1.2.16 - 2020-08-10

### Added
- Add `wishlist/lists/purge-inactive-lists` console command.
- Provide the `list` object to controller actions, to allow usage like `{{ redirectInput('lists/{id}') }}`. (thanks @brandonohara).
- Add `purgeEmptyListsOnly` and `purgeEmptyGuestListsOnly` config settings.

### Fixed
- Improve error-handling for some template functions, to guard against errors.

## 1.2.15 - 2020-06-30

### Fixed
- Return list reference on `wishlist/lists/create`. (thanks @BrandonJamesBorders).

## 1.2.14 - 2020-06-15

### Added
- Add `wishlist/lists/update` action to enable list updating from the front-end.

## 1.2.13 - 2020-06-09

> {warning} Please note the deprecation of `item` for Ajax requests. If you're using Ajax to handle the response from add/delete/toggle, please adjust your Javascript code that handles this to use `items`.

### Added
- Full item model is now included in Ajax responses for `toggle` requests.

### Fixed
- Fix incorrect return values for add/delete/toggle for Ajax requests.

### Deprecated
- `item` is now deprecated in Ajax responses for add/delete/toggle actions, and will be removed in the next major release. Please adjust your code to instead rely on `items` which is an array of returned Wishlist items. This is because these actions can support multiple items, rather than just a single one.

## 1.2.12 - 2020-05-31

> {warning} Please note the change in default behaviour for `purgeInactiveLists`.

### Changed
- Change `purgeInactiveLists` to be on by default. This will prevent your wishlists from getting out of control.

## 1.2.11 - 2020-05-29

### Added
- Add `item` model to add/remove ajax actions.
- Implement GraphQL for items and lists. See [docs](https://verbb.io/craft-plugins/wishlist/docs/developers/graphql).

## 1.2.10 - 2020-05-16

> {warning} Please note the change in default behaviour for `mergeLastListOnLogin`.

### Changed
- Change `mergeLastListOnLogin` to be off by default. User lists won't be merged automatically, by default.

## 1.2.9 - 2020-05-14

### Added
- Add `resave/wishlist-items` console command.
- Add `resave/wishlist-lists` console command.

### Fixed
- Fix potential error when fetching an items list, when it doesn’t exist.

## 1.2.8 - 2020-05-12

### Added
- Return “items” when toggling an item. This will be the item ID and the action taken upon an item ('added' or 'removed').

## 1.2.7 - 2020-05-12

### Added
- Add `action` param to all item and list controller actions

## 1.2.6 - 2020-04-16

### Fixed
- Fix logging error `Call to undefined method setFileLogging()`.

## 1.2.5 - 2020-04-16

### Added
- Add `mergeLastListOnLogin`, on by default to merge guests’ lists when logging in with existing saved lists.

### Fixed
- Ensure saved lists for users aren’t overridden on next login.

## 1.2.4 - 2020-04-15

### Changed
- File logging now checks if the overall Craft app uses file logging.
- Log files now only include `GET` and `POST` additional variables.

## 1.2.3 - 2020-04-07

### Fixed
- Fix managing lists on the front-end and requiring permissions.

## 1.2.2 - 2020-04-01

### Fixed
- Only allow editing of list types if editable.
- Fix default data when installing conflicting with project config.
- Ensure plugin project config is removed when uninstalling.

## 1.2.1 - 2020-01-30

### Added
- Allow list actions to be callable via URL.
- Add `manageDisabledLists` config setting to manage disabled lists and their items (default to true).

### Fixed
- Fix error when adding a new item to list in the CP.
- Fix unable to update the element for an item through the CP.

## 1.2.0 - 2020-01-29

### Added
- Craft 3.4 compatibility.

## 1.1.2 - 2020-01-18

### Fixed
- Fix project config error.

## 1.1.1 - 2020-01-18

### Fixed
- Fix list items having incorrect search attributes.

## 1.1.0 - 2020-01-10

### Added
- Add project config support.
- Add support for add/delete/toggle multiple items. See [docs](https://verbb.io/craft-plugins/wishlist/docs/template-guides/managing-items)
- Add `purgeInactiveGuestListsDuration` to set times for guest lists to be purged, separate to user lists. This is default to 1 day.
- Add purge lists to Craft's garbage collection.
- Add guest list to user list when logging in.
- Add email share action for lists. Users can directly and easily send their list via email.
- Allow managing of list items in the CP, including add and delete.

### Changed
- Add `forceSave` to `craft.wishlist.lists()` to force a new list to be generated.

### Fixed
- Fixed SQL error for PostgreSQL. (thanks @Tam).
- Fix `craft.wishlist.item()` when called for a specific list.
- Fix issue when calling multiple lists in the same request not returning the correct list.

## 1.0.6 - 2019-03-02

### Added
- Add update controller action for items.

### Fixed
- Fix title on CP edit item page.
- Fix saving items in the CP.
- Fix missing delete action for items

## 1.0.5 - 2019-03-01

### Fixed
- Fix setting field params via URL not working correctly.

## 1.0.4 - 2019-02-27

### Fixed
- Fix purge function to only remove lists with zero items.

## 1.0.3 - 2019-02-27

### Fixed
- Fix typo in purge lists function.

## 1.0.2 - 2019-02-26

### Fixed
- Fix permissions for lists.
- Fix permissions for list types.
- Fix sidebar menu for using plugin name override.

## 1.0.1 - 2019-02-17

### Added
- Adding option to provide a list type handle or id when adding an Item. (thanks @echantigny).

### Fixed
- Fix owner column not being correct.
- Correct AJAX action for list type deletion. (thanks @AugustMiller).
- Add routing rule for index of list type. (thanks @echantigny).
- Fix error thrown when viewing list when created in the CP. (thanks @echantigny).

## 1.0.0 - 2018-11-26

- Initial release.
