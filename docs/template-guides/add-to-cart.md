# Add to Cart
A great feature for a Commerce site is to allow your customers to create wishlist's of product they want to purchase, saved to their account for later purchase. To provide an even more seamless user experience would be to allow customers to add these wishlist items to their cart to purchase.

That's exactly what you can do with the following code.

First, you'll want to add some purchasables to your list - commonly Commerce variants, but custom purchasables are supported.

```twig
{% for product in craft.products().type('clothing').all() %}
    {% for variant in product.variants %}
        <form method="POST">
            <input type="hidden" name="action" value="wishlist/items/add">
            {{ csrfInput() }}

            <input type="hidden" name="elementId" value="{{ variant.id }}">
            <input type="hidden" name="elementSiteId" value="{{ variant.siteId }}">

            <input type="submit" value="Add {{ variant.title }} to List">
        </form>
    {% endfor %}
{% endfor %}
```

Once variants are in your list, you can add all of them to your cart in a single request:

```twig
{% set list = craft.wishlist.getUserList() %}

{% if list.id %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        <input type="submit" value="Add to Cart">
    </form>
{% endif %}
```

This will look through any Purchasable objects in the list, and add it to your cart.

The `list.id` check hides the button from a visitor who hasn't saved anything yet, because their list has no ID to add to the cart.

## Adding a Shared List to the Cart

A visitor can also add products from a publicly shared list to their own cart. Include both the list ID and its sharing reference so Wishlist can verify that the visitor received the shared-list URL.

```twig
{% set reference = craft.app.request.getParam('id') %}
{% set list = null %}

{% if reference is not empty and reference is not iterable %}
    {% set list = craft.wishlist.lists(false).reference(reference ~ '').one() %}
{% endif %}

{% if list %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">
        <input type="hidden" name="reference" value="{{ list.reference }}">

        <input type="submit" value="Add to Cart">
    </form>
{% endif %}
```

Only look up a shared list when the reference is present and isn't an array, as the example does, so a request with a missing or malformed `reference` doesn't cause an error.

Shared-list visitors can supply quantities, notes and line-item options for their own cart. Only the list owner or a user with permission to manage the list can remove or clear source items, or copy the list’s and items’ custom fields into cart options.

You can even tell Wishlist to use the values in your List or Item custom fields as Line Item Options for the added line item in the cart.

```twig
{% set list = craft.wishlist.getUserList() %}

{% if list.id %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">
        <input type="hidden" name="populateListFieldOptions" value="true">
        <input type="hidden" name="populateItemFieldOptions" value="true">

        <input type="submit" value="Add to Cart">
    </form>
{% endif %}
```


Each option is named after its field’s handle, and what it holds depends on the field:

- Text, number and country fields give a single value you can print.
- Dropdown, radio buttons and button group fields give an array with the `label` and `value` of the chosen option. Checkboxes and multi-select fields give a list of these.
- Date and time fields give an array with a `date`, which is empty if nothing was chosen.
- Relation fields give an array of element IDs. Use the `join` filter to print them.
- Colour, Icon, Money, Link, Table, Matrix, Addresses and Content Block fields give an array, so print the parts you need. JSON fields give the data they hold.

```twig
{{ lineItem.options.size.label }}
{{ lineItem.options.extras|column('label')|join(', ') }}

{% if lineItem.options.deliveryDate %}
    {{ lineItem.options.deliveryDate.date|date }}
{% endif %}
```

For even greater flexibility, you can include a few other useful bits of information, such as quantity or line item options. You might even have these saved as custom fields on the Item object.

```twig
{% set list = craft.wishlist.getUserList() %}

{% if list.id %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        {% for item in list.getItems() %}
            <input type="hidden" name="purchasables[{{ item.id }}][qty]" value="10">
            <input type="hidden" name="purchasables[{{ item.id }}][options][test]" value="Some Value">
        {% endfor %}

        <input type="submit" value="Add to Cart">
    </form>
{% endif %}
```

The above will add only the purchasables you supply to the cart. For example, you might want to allow adding individual items to your cart.

```twig
{% set list = craft.wishlist.getUserList() %}

{% for item in list.getItems() %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        <input type="hidden" name="purchasables[{{ item.id }}][qty]" value="1">
        <input type="hidden" name="purchasables[{{ item.id }}][options][test]" value="Some Value">

        <input type="submit" value="Add to Cart">
    </form>
{% endfor %}
```

If you had 5 items in your list, you'll have 5 `<form>` elements outputted. Each would have their own "Add to Cart" button.

## Removing from List
You can also set items to be removed from the list, once added to the cart. By default, items will remain in the users wishlist.

When adding the entire list to the cart, you can clear all items from the list.

```twig
{% set list = craft.wishlist.getUserList() %}

{% if list.id %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">
        <input type="checkbox" name="clearList" value="true" checked>

        <input type="submit" value="Add to Cart">
    </form>
{% endif %}
```

We're using a checkbox field to allow the user to opt-in or out of this behaviour, but you could also make this a hidden input.

Similarly, if you were adding items individually to the cart:

```twig
{% set list = craft.wishlist.getUserList() %}

{% for item in list.getItems() %}
    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/add-to-cart">
        {{ csrfInput() }}
        {{ redirectInput('/shop/cart') }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        <input type="hidden" name="purchasables[{{ item.id }}][qty]" value="1">
        <input type="hidden" name="purchasables[{{ item.id }}][options][test]" value="Some Value {{ item.id }}">
        <input type="checkbox" name="purchasables[{{ item.id }}][removeFromList]" value="true" checked>

        <input type="submit" value="Add to Cart">
    </form>
{% endfor %}
```

The above would only add the chosen item to the cart, and also remove only the chosen it from the list.
