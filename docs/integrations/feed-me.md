# Feed Me
Wishlist adds two element types to [Feed Me](https://plugins.craftcms.com/feed-me), so you can import lists and their items from JSON, XML or CSV. This is useful for moving wishlists from another site, such as rebuilding a store and bringing each customer's saved products across, or for creating lists in bulk from another system.

Install Feed Me alongside Wishlist, then create a feed as you normally would. When you choose the element type, you'll see **Wishlist List** and **Wishlist Item**. Both ask for a **List Type**, and the feed only creates and updates lists or items of that type.

Users must exist before you import their lists, because both element types link to existing users. If you're moving users from another site as well, import them first with Feed Me's own User element type.

## Importing Lists
A **Wishlist List** feed creates one list per row. You can map the following, along with any custom fields in the list type's list field layout.

- **Title**. If you don't map it, the list is named after its list type, the same as a list created on the front end.
- **Reference**. The list's reference is used in share and PDF links. Import it to keep those links working after a move, or leave it unmapped to create a new one. A reference can be up to 10 characters long, and a row with a longer one isn't imported, so shorten them in the feed first and keep each one different.
- **Owner**. Match users by email, ID, username, full name or a custom field on the user field layout. When a value is blank or doesn't match anyone, the list is given to the **Default Owner** you choose. Without a **Default Owner**, a new list is imported as a guest's list, and guest lists are [deleted with their items](docs:feature-tour/lists) after a day by default.
- **Default List**. Whether this is the owner's default list of this type.
- **Date Created** and **Enabled**. The date is only used when the feed creates a list, and a list that already exists keeps its original date.

To re-run a list feed without creating duplicates, choose **Reference** as the unique identifier. If each person only ever has one list of this type, **Owner** works as well. Leave **Default Owner** empty when you do this, so a row whose owner isn't found is skipped. Otherwise, all of those rows update the same list.

Don't combine **Owner** with **Title** or a custom field as unique identifiers. A row whose owner isn't found can then overwrite someone else's list.

## Importing Items
A **Wishlist Item** feed adds one item per row. Each item needs a list and an element.

The **List** field finds the list to add the item to. Choose how the feed's value should be matched.

- **List ID**, **Reference** or **Title** find a list of the feed's list type.
- **Owner Email**, **Owner Username** or **Owner ID** find that person's list of this type, preferring their default list. Enable **Create a list for owners who don't have one** to create a list for anyone who doesn't have one yet.

Matching by owner means a single feed of items can rebuild everyone's wishlist without importing the lists first. Import the lists first when you need their titles, references, dates or custom fields.

The **Element** field is the element being saved, such as an entry or a Commerce product. Choose its element type, then how the feed's value is matched. You can match by ID, title, slug, URI, SKU (when Commerce is installed), or a custom field.

You can also map the item's **Options** as a JSON object, such as `{"size":"9"}`, along with **Date Created**, **Enabled** and any custom fields in the list type's item field layout. As with lists, the date is only used for new items.

To re-run an item feed without creating duplicates, choose both **List** and **Element** as unique identifiers.

A list can hold the same element more than once with different options, such as a shirt in two sizes. If your feed has rows like that, choose **Options** as a unique identifier along with **List** and **Element**. Otherwise the second row matches the item from the first, and either replaces its options or is skipped. With **Options** chosen, a row whose options have changed since the last run adds a new item, and the earlier one stays in the list.

## An Example Migration
Say you're moving a Commerce store to a new site. On the old site, export the lists and the items as two JSON files. The list export has one entry per list.

```json
{
    "lists": [
        {
            "reference": "x7Hk2pQa9z",
            "title": "Birthday Ideas",
            "owner": "alice@example.com",
            "created": "2023-05-01 10:00:00"
        }
    ]
}
```

The item export has one entry per item, with the reference of the list it belongs to and the SKU of the variant that was saved.

```json
{
    "items": [
        { "list": "x7Hk2pQa9z", "sku": "SHOE-RED-9", "options": "{\"size\":\"9\"}" },
        { "list": "x7Hk2pQa9z", "sku": "HAT-BLUE", "options": "" }
    ]
}
```

Create a **Wishlist List** feed from the first file, with `lists` as the primary element. Map **Reference**, **Title**, **Owner** (matched by email) and **Date Created**, and choose **Reference** as the unique identifier.

Then create a **Wishlist Item** feed from the second file, with `items` as the primary element. Map **List** to `list`, matched by **Reference**. Map **Element** to `sku`, with the element type set to **Variant** and matched by **SKU**, and map **Options** to `options`. Choose **List**, **Element** and **Options** as the unique identifiers.

Run the list feed first, then the item feed.

## Rows That Can't Be Imported
A row in an item feed is skipped when its list, owner or element can't be found, when its element type isn't supported, or when its options aren't valid JSON. The Feed Me logs show the reason, such as “No list of this type found where `reference` is `x7Hk2pQa9z`.”

A row in a list feed is still imported when its owner isn't found, unless **Owner** is the only unique identifier. The logs show an error for each list that's saved without an owner.

When you run a feed from the console, add `--continue-on-error` to carry on past a skipped row. Without it, Feed Me stops at the first one.

```bash
php craft feed-me/feeds/queue 1 --continue-on-error
```
