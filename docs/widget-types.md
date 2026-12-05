# Widget type discovery, encoding and rendering

JOOWP-178 covers four stock WordPress Core REST operations in `wp/v2/widget-types`. The SDK runs outside WordPress and uses its REST API with caller-supplied Application Password credentials. The methods require a WordPress account allowed to manage widgets; anonymous and subscriber calls are denied by the stock fixture.

```php
$widgets = $site->widgetTypes();
$all = $widgets->list();
$text = $widgets->get('text');

$markup = '<p>Tiếng Việt <strong>đúng</strong></p>';
$formData = http_build_query([
    'widget-text[2][title]' => 'Example',
    'widget-text[2][text]' => $markup,
], '', '&', PHP_QUERY_RFC3986);
$encoded = $widgets->encode('text', formData: $formData);
$rendered = $widgets->render('text', $encoded->instance);
echo $rendered->preview;
```

| SDK method | REST operation | Typed result |
| --- | --- | --- |
| `list(query)` | `GET /wp/v2/widget-types` | `list<WidgetTypeRecord>` |
| `get(id, query)` | `GET /wp/v2/widget-types/{id}` | `WidgetTypeRecord` |
| `encode(id, instance, formData)` | `POST /wp/v2/widget-types/{id}/encode` | `WidgetEncodeResult` |
| `render(id, instance)` | `POST /wp/v2/widget-types/{id}/render` | `WidgetRenderResult` |

`WidgetTypeRecord` maps `id`, `name`, `description`, `is_multi` and `classname`; omitted fields are `null`, and extra registered fields stay in `additional`. `WidgetEncodeResult` retains the HTML `form`, HTML `preview`, encoded `instance` and extra fields. `WidgetRenderResult` retains the HTML `preview` and extra fields. The SDK does not sanitize or reformat HTML supplied by WordPress.

`encode()` accepts the current instance and/or serialized widget `form_data` because the live endpoint advertises both arguments. For the stock text widget, sending only a raw current instance does not apply a new text value. Submit the form data, then pass the `instance` returned by `encode()` to `render()`. WordPress's render preview may contain a complete HTML document and dynamic page content; inspect the desired widget markup rather than assuming a fixed byte-for-byte page. Neither method stores a widget instance on the site.

Widget type IDs must match the stock route's alphanumeric, underscore or hyphen syntax. Malformed IDs or non-object instances fail locally with `wordpresssdk.request.invalid`. Malformed responses fail with `wordpresssdk.response.invalid`. WordPress's 401, 403 and 404 errors retain the SDK's unauthorized, forbidden and missing categories. The installed Composer consumer verifies live OPTIONS, direct REST, HTML formatting, denial and cleanup on WordPress 7.1.5, 7.0.9 and 6.9.12.
