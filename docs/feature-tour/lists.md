# Lists
Lists are simply that - a list of elements for a particular user. Any element on your Craft site can be added to a list, such as Entries, Categories and Commerce Products/Variants. A default list is always created for a user when they first add an item to their list. Use the [Template Guides](docs:template-guides/managing-items) to allow users to manage the items in their list.

![A Wishlist list and its items in the control panel](../../screenshots/wishlist-list.png)

## Persisting Lists
All lists are saved in Craft. A logged-in user’s lists belong to their account, so they’ll need to log in to see them.

A guest’s lists are linked to their browser by a cookie, and they can return to their lists for as long as the browser keeps that cookie. By default, it only lasts until they close their browser. To let guests come back later, set [`cookieExpiry`](docs:get-started/configuration#cookieexpiry) to how long the cookie should last.

Wishlist also removes guest lists that haven’t been updated for a day, including any items in them. If you keep the cookie for longer than that, increase [`purgeInactiveGuestListsDuration`](docs:get-started/configuration#purgeinactiveguestlistsduration) to match.

## Sharing Lists
A benefit of creating lists is being able to share them, be it a wishlist of items for a Commerce store, or even just to share bits of content a user has liked. It's easy to create and share lists and their contents publicly via a URL.

See the [Template Guide](docs:template-guides/sharing-lists).

## Add to Cart
Through a single function, you can provide your customers a way to automatically add their wishlist items to their cart. This provides an excellent shopping experience that's quick and easy, promoting more sales for your shop!

See the [Template Guide](docs:template-guides/add-to-cart).

## List Types
A default List Type named `Wishlist` is created for you when you install the plugin. You're free to rename or change this, but It's important to always have a default List Type set so that new list creators will be using the nominated default information.

It's also in List Types where you can set any custom fields for both lists and list items. These custom fields can be populated by users when adding or creating lists, for any additional information you require for your use-cases.

If you mark one of these fields as required, it's only enforced when someone edits an enabled list or item in a control panel slideout, or edits an enabled list inline on the **Lists** page. Front-end forms and the control panel's own list and item edit pages can still save it empty, so add the `required` attribute to the inputs in your own forms to have the visitor's browser ask for a value.
