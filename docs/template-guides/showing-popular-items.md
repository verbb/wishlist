# Showing Popular Items

You can show visitors what other people are saving, such as a "Most saved courses" panel on a landing page, or a note on a product page saying how many lists it's in. These use the same figures as the [popular items widgets](docs:feature-tour/popular-items) in the control panel, so a save means one list containing the element, and only lists that currently exist are counted. The figures are totals only and never say who saved an item.

## List the Most Saved Items

`craft.wishlist.mostSaved()` returns the most saved elements, most saved first. Each result is keyed by the element's ID and has these values.

| Key | Value |
| --- | --- |
| `elementId` | The ID of the saved element. |
| `elementType` | The element's class, such as `craft\elements\Entry`. |
| `saves` | How many lists the element is saved to. |

The results don't include the elements themselves, so you can fetch them with your own element query and keep control over which ones visitors see. Pass the IDs to the query with `fixedOrder()` to keep the ranking, then look up each element's count by its ID.

This example assumes a Courses section and lists its five most saved entries. Put it in any template where you want the list to appear.

```twig
{% set mostSaved = craft.wishlist.mostSaved({
    elementType: 'craft\\elements\\Entry',
    limit: 20,
}) %}

{% set courses = craft.entries()
    .section('courses')
    .id(mostSaved|keys)
    .fixedOrder()
    .limit(5)
    .all() %}

{% if courses %}
    <h2>Most Saved Courses</h2>

    <ol>
        {% for course in courses %}
            <li>
                {% set saves = mostSaved[course.id].saves %}

                <a href="{{ course.url }}">{{ course.title }}</a>
                ({{ saves }} {{ saves == 1 ? 'save' : 'saves' }})
            </li>
        {% endfor %}
    </ol>
{% endif %}
```

Visitors see up to five courses, most saved first, each with its number of saves. If nothing has been saved yet, the heading and list don't appear.

The example asks Wishlist for 20 results and the entry query trims them to 5. Your element query leaves out disabled entries and entries from other sections, so asking for a few extra makes sure you still have enough to show. Without a `limit`, `mostSaved()` returns 10 results.

`mostSaved()` counts the saved items again each time it runs, whatever the `limit`, which can slow a page down on a site with tens of thousands of them. Put the whole example inside a `{% cache %}` tag to keep the finished panel for a while instead.

```twig
{% cache globally using key 'most-saved-courses' for 1 hour %}
    {# The Most Saved Courses example goes here #}
{% endcache %}
```

Every page on the same site that shows the panel then shares one copy, and its figures can be up to an hour old.

To rank recent saves, add `since` with a date or a relative date string. This lists the products saved most over the last 30 days, using Commerce's product query.

```twig
{% set mostSaved = craft.wishlist.mostSaved({
    elementType: 'craft\\commerce\\elements\\Product',
    since: '-30 days',
    limit: 20,
}) %}

{% set products = craft.products()
    .id(mostSaved|keys)
    .fixedOrder()
    .limit(8)
    .all() %}
```

This assumes people save products to their lists. If your add-to-list buttons save variants instead, use `craft\\commerce\\elements\\Variant` and `craft.variants()`.

## Show How Many Lists an Item Is In

`craft.wishlist.saveCount()` returns how many lists an element is saved to, as a number. Pass it the element, such as the entry on the current page.

```twig
{% set saves = craft.wishlist.saveCount(entry) %}

{% if saves %}
    <p>Saved to {{ saves }} {{ saves == 1 ? 'wishlist' : 'wishlists' }}.</p>
{% endif %}
```

A course saved to three lists shows "Saved to 3 wishlists." A course nobody has saved shows nothing.

## Narrow the Results

Both calls take an optional set of criteria. Leave a criterion out to include everything.

| Criterion | What It Does |
| --- | --- |
| `listType` | Only count lists of this list type, by handle, such as `'favourites'`. Accepts an array of handles. |
| `listTypeId` | Only count lists of this list type, by ID. Accepts an array of IDs. |
| `elementType` | Only count elements of this class, such as `'craft\\elements\\Entry'`. |
| `siteId` | Only count items saved from this site. |
| `since` | Only count items saved on or after this date. Accepts a date or a string such as `'-7 days'` or `'2026-01-01'`. |
| `limit` | The number of results `mostSaved()` returns. The default is 10. |

For example, this counts how many Favourites lists the current entry has been added to this year.

```twig
{% set saves = craft.wishlist.saveCount(entry, {
    listType: 'favourites',
    since: '2026-01-01',
}) %}
```

An unknown criterion, or a `since` value that isn't a date, throws an error, so a typo shows up straight away instead of quietly counting everything.
