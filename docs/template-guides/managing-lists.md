# Managing Lists

Guest visitors can create up to 10 lists per 15 minutes and retain up to 20 active lists. Guest creation limits use both the current client address and guest identity; multi-node deployments must use shared persistent cache and mutex implementations so rate limits apply across every node.

You can Add, Delete or Clear lists, and its recommended that these options should only be available to registered users to prevent abuse.

The URL examples on this page need the [`allowGetListActions`](docs:get-started/configuration#allowgetlistactions) setting, which lets these actions accept GET requests. Turn it off to require POST requests with CSRF protection, and use the form examples instead.

## Add List

::: code
```twig Form
<form method="POST">
    <input type="hidden" name="action" value="wishlist/lists/create">
    {{ csrfInput() }}

    {# Optional: Pass a custom title #}
    <input type="hidden" name="title" value="Favourites">

    {# Optional: Pass content for custom fields #}
    <input type="hidden" name="fields[myField]" value="My Value">

    {# Optional: Pass a specific list type ID #}
    <input type="hidden" name="typeId" value="2">

    <input type="submit" value="Create New List">
</form>
```

```twig URL
<a href="{{ actionUrl('wishlist/lists/create', { title: 'Favourites', fields: { myField: 'My Value' } }) }}">
    Create New List
</a>
```
:::

## Update List

::: code
```twig Form
<form method="POST">
    <input type="hidden" name="action" value="wishlist/lists/update">
    {{ csrfInput() }}

    <input type="hidden" name="listId" value="234">

    {# Optional: Pass a custom title #}
    <input type="hidden" name="title" value="New Title">

    {# Optional: Pass a specific list type ID #}
    <input type="hidden" name="typeId" value="2">

    <input type="submit" value="Update">
</form>
```

```twig URL
<a href="{{ actionUrl('wishlist/lists/update', { listId: list.id, title: 'New Title' }) }}">
    Update List
</a>
```
:::

When you change a list's type with `typeId`, send its custom field values in a second request, once the type has changed. Values sent in the same request as the new type can be lost.


## Delete List

::: code
```twig Form
{% for list in craft.wishlist.lists().all() %}
    <h3>{{ list.title }}</h3>

    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/delete">
        {{ csrfInput() }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        {# Optional: Pass a specific list type ID #}
        <input type="hidden" name="typeId" value="2">

        <input type="submit" value="Delete List">
    </form>
{% endfor %}
```

```twig URL
<a href="{{ actionUrl('wishlist/lists/delete', { listId: list.id }) }}">
    Delete List
</a>
```
:::


## Clear List

::: code
```twig Form
{% for list in craft.wishlist.lists().all() %}
    <h3>{{ list.title }}</h3>

    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/clear">
        {{ csrfInput() }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        {# Optional: Pass a specific list type ID #}
        <input type="hidden" name="typeId" value="2">

        <input type="submit" value="Clear List">
    </form>
{% endfor %}
```

```twig URL
<a href="{{ actionUrl('wishlist/lists/clear', { listId: list.id }) }}">
    Clear List
</a>
```
:::


## Duplicate List
You can also duplicate a list, including any list items. This can be useful when a user wants to start a new list from one they already have, such as reusing last year's gift list. The duplicate is assigned to the current user.

This requires either a `listId` or `reference` to the origin list to duplicate. The user must be logged in and own the list, unless they have permission to manage other users' lists of that type. Anyone else gets a 403 error. Requiring a logged-in user also protects against mass-duplication of lists anonymously.

```twig
{% for list in craft.wishlist.lists().all() %}
    <h3>{{ list.title }}</h3>

    <form method="POST">
        <input type="hidden" name="action" value="wishlist/lists/duplicate-list">
        {{ csrfInput() }}

        <input type="hidden" name="listId" value="{{ list.id }}">

        <input type="submit" value="Duplicate List">
    </form>
{% endfor %}
```


## Message Flash
When performing any of the above actions a "Flash message" will appear based on whether the task you complete was successful or failed. You can modify these messages for your own needs by providing extra params in your request.

```twig
<form method="POST">
    <input type="hidden" name="action" value="wishlist/lists/update">
    <input type="hidden" name="successMessage" value="{{ 'Successfully updated!' | hash }}">
    <input type="hidden" name="failMessage" value="{{ 'Unable to update your list' | hash }}">
    {{ csrfInput() }}

    <input type="hidden" name="listId" value="234">

    <input type="submit" value="Update List">
</form>
```

The above shows by providing a `successMessage` or `failMessage` param in your request, you can set the flash message that appears when this form is submitted.
