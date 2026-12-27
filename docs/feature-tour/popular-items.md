# Popular Items

Wishlist can tell you how many people are using lists and which items they save most often, without opening each list. On a coursework site, an editor might check which lessons students save before deciding what to include in next term's course. A store might check which products are saved most before planning a sale.

These figures appear in two dashboard widgets, and as a count in the sidebar of each element's edit page. To show popular items to visitors on the front end, see [Showing Popular Items](docs:template-guides/showing-popular-items).

## What Counts as a Save

A save is one list containing an element. If someone adds the same product to their list twice with different options, such as two sizes, that's still one save. An element saved to five different lists has five saves.

The figures count the lists that exist right now. Lists and items in the trash aren't counted, and neither are elements that have been deleted. Inactive lists removed by Wishlist's [purge settings](docs:get-started/configuration#purgeinactivelists) are gone for good, so they don't count either. By default, a signed-in user's list is only purged once it's empty, while a guest's list is purged after a day of inactivity even if it has items in it. That means the figures show what people are interested in at the moment, rather than a full history of everything ever saved.

## Add the Dashboard Widgets

Go to **Dashboard** in the control panel, click **New widget** and choose **Wishlist Usage** or **Most Saved Items**. Each person sets up their own dashboard, so an editor can add widgets for the list types and items they care about.

### Wishlist Usage

**Wishlist Usage** gives a quick picture of how many people are using lists.

| Figure | What It Counts |
| --- | --- |
| Lists | Every list, for signed-in users and guests. |
| Users with Lists | Signed-in users who have at least one list. |
| Guest Lists | Lists that belong to a guest's browser session instead of a user account. |
| Saved Items | Every item across those lists. |
| Unique Saved Items | How many different elements have been saved, however many lists each one is in. |

Use the **List Type** setting to count a single list type, such as a separate Favourites type, instead of all of them. Guests can't be counted as people, because one person might use several browsers, so they're counted by list instead.

### Most Saved Items

**Most Saved Items** ranks elements by how many lists they've been saved to, with the most saved first. Each row shows the element and its number of saves, and you can click the element to open it. Elements you don't have permission to view, or that don't have an edit page of their own, aren't linked.

For the coursework example, set **Element Type** to **Entries** and **Date Range** to **Last 90 days** to see which lessons students have saved this term. The widget offers the element types that have been saved to a list at least once.

The **Date Range** setting counts items saved within that period, so **Last 30 days** shows what's been popular recently, while **All time** includes every save that still exists. **List Type** limits the ranking to one list type, and **Limit** sets how many items to show, up to 100. On a multi-site install, **Site** counts only items saved from one site.

Disabled elements stay in the ranking, so you can see that a product people want is currently switched off.

## Check an Item's Saves

When you edit an entry, product or any other element that people can save, the sidebar shows **Wishlist Saves** with the number of lists it's in, across all sites. A draft shows the count for the element it belongs to. The count appears for element types that have been saved to a list at least once, so it doesn't clutter edit pages for things nobody saves, like assets on a site that only saves products.

## Who Can See the Figures

The widgets and the sidebar count only include lists of the types a person can manage, set by the **Manage “{type}” lists** permission. Someone who can manage the Wishlist type but not a Gift Registry type sees figures for Wishlist lists only. Anyone without permission to manage any list type isn't offered the widgets and doesn't see the sidebar count. See [Permissions](docs:feature-tour/permissions) for how to give access.
