#!/usr/bin/env python3
"""Export route arguments and OPTIONS schemas from a disposable WordPress site."""

import base64
from collections import Counter
import json
import os
from pathlib import Path
import re
import sys
import tempfile
import urllib.error
import urllib.request
import xmlrpc.client


def family_for_route(route: str) -> int:
    if route in ("/", "/wp/v2", "/wp-block-editor/v1", "/wp-site-health/v1"):
        return 0  # Discovery/index routes sit outside the 49 resource families.
    if route.startswith("/batch/v1"):
        return 47
    if route.startswith("/oembed/1.0"):
        return 48
    if route.startswith("/wp-abilities/v1"):
        return 46
    if route.startswith("/wp-site-health/v1"):
        return 20
    if route.startswith("/wp-block-editor/v1/"):
        return {
            "export": 44, "navigation-fallback": 33, "url-details": 45,
        }[route.split("/")[3]]
    if not route.startswith("/wp/v2/"):
        raise ValueError(f"Unclassified WordPress REST route: {route}")

    segment = route.split("/")[3]
    if segment == "block-patterns" and route.startswith("/wp/v2/block-patterns/categories"):
        return 26
    if segment in ("posts", "pages", "blocks", "menu-items", "navigation", "templates", "template-parts"):
        if "/revisions" in route:
            return 36 if segment in ("templates", "template-parts") else 32 if segment == "navigation" else 4
        if "/autosaves" in route:
            return 36 if segment in ("templates", "template-parts") else 5
    if segment == "users" and "/application-passwords" in route:
        return 15

    families = {
        "posts": 1, "pages": 2, "media": 6, "comments": 7,
        "categories": 8, "tags": 9, "taxonomies": 11, "types": 12,
        "statuses": 13, "users": 14, "search": 16, "settings": 17,
        "plugins": 18, "themes": 19, "blocks": 21, "block-types": 22,
        "block-renderer": 23, "block-directory": 24, "block-patterns": 25,
        "pattern-directory": 27, "menus": 28, "menu-items": 29,
        "menu-locations": 30, "navigation": 31, "templates": 34,
        "template-parts": 35, "global-styles": 37, "sidebars": 38,
        "widgets": 39, "widget-types": 39, "font-families": 40,
        "font-collections": 41, "icons": 42, "icon-collections": 42,
        "view-config": 43, "wp_pattern_category": 26,
    }
    if segment not in families:
        raise ValueError(f"Unclassified WordPress REST route: {route}")
    return families[segment]


def representative_value(name: str, route: str, pattern: str) -> str:
    if name in ("id", "parent", "font_family_id"):
        if ("/templates/" in route or "/template-parts/" in route) and "[\\d]+" not in pattern:
            return "twentytwentysix//index"
        return "1"
    if name == "name":
        if "/block-types/" in route:
            return "paragraph"
        if "/block-renderer/" in route:
            return "core/paragraph"
        if "/wp-abilities/" in route:
            return "core/get-site-info"
        return "core/heart"
    return {
        "stylesheet": "twentytwentysix",
        "type": "post",
        "status": "publish",
        "taxonomy": "category",
        "user_id": "me",
        "uuid": "00000000-0000-0000-0000-000000000000",
        "namespace": "core",
        "plugin": "hello",
        "location": "primary",
        "slug": "test",
        "collection": "core",
    }.get(name, "test")


def sample_route(route: str) -> str:
    """Replace named PCRE captures while respecting nested groups and classes."""
    result = []
    index = 0
    while index < len(route):
        if not route.startswith("(?P<", index):
            result.append(route[index])
            index += 1
            continue

        name_end = route.index(">", index + 4)
        name = route[index + 4:name_end]
        depth = 1
        cursor = name_end + 1
        escaped = False
        in_class = False
        while cursor < len(route) and depth:
            char = route[cursor]
            if escaped:
                escaped = False
            elif char == "\\":
                escaped = True
            elif char == "[":
                in_class = True
            elif char == "]":
                in_class = False
            elif not in_class and char == "(":
                depth += 1
            elif not in_class and char == ")":
                depth -= 1
            cursor += 1
        if depth:
            raise ValueError(f"Unclosed named route capture: {route}")
        pattern = route[name_end + 1:cursor - 1]
        result.append(representative_value(name, route, pattern))
        index = cursor

    concrete = "".join(result)
    if not re.fullmatch(route, concrete):
        raise ValueError(f"Representative URL does not match WordPress route: {route} -> {concrete}")
    return concrete


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, request, fp, code, message, headers, newurl):
        return None


def get_json(opener, url: str, method: str, auth: str):
    request = urllib.request.Request(
        url, headers={"Authorization": auth, "Accept": "application/json"}, method=method
    )
    with opener.open(request, timeout=10) as response:
        if response.status != 200:
            raise ValueError(f"{method} returned HTTP {response.status}")
        return json.load(response)


def live_wordpress_version(opener, origin: str, username: str, password: str) -> str:
    body = xmlrpc.client.dumps(
        (0, username, password, ["software_version"]),
        methodname="wp.getOptions",
    ).encode()
    request = urllib.request.Request(
        origin + "/xmlrpc.php",
        data=body,
        headers={"Content-Type": "text/xml"},
        method="POST",
    )
    with opener.open(request, timeout=10) as response:
        values, _ = xmlrpc.client.loads(response.read())
    options = values[0]
    version = options.get("software_version", {}).get("value") if isinstance(options, dict) else None
    if not isinstance(version, str):
        raise ValueError("Disposable WordPress did not report its software version.")

    return version


def write_snapshot(output: Path, content: str) -> None:
    temporary = None
    try:
        with tempfile.NamedTemporaryFile(
            mode="w", encoding="utf-8", dir=output.parent,
            prefix=output.name + ".tmp.", delete=False,
        ) as handle:
            temporary = Path(handle.name)
            handle.write(content)
            handle.flush()
            os.fsync(handle.fileno())
        temporary.chmod(0o644)
        os.replace(temporary, output)
    finally:
        if temporary is not None:
            temporary.unlink(missing_ok=True)


def normalize(value, origin: str):
    if isinstance(value, str):
        return (value.replace(origin + "/wp-json/", "{REST_ROOT}")
                .replace(origin + "/index.php?rest_route=/", "{REST_ROOT}")
                .replace(origin + "/?rest_route=/", "{REST_ROOT}")
                .replace(origin, "{SITE_ORIGIN}"))
    if isinstance(value, dict):
        return {key: normalize(item, origin) for key, item in value.items()}
    if isinstance(value, list):
        return [normalize(item, origin) for item in value]
    return value


def main() -> int:
    if len(sys.argv) != 2:
        raise SystemExit("Usage: tools/export-rest-contract.py <output-json>")
    port = os.environ.get("WP_TEST_PORT", "")
    version = os.environ.get("WP_TEST_WP_VERSION", "")
    username = os.environ.get("WP_TEST_ADMIN_USER", "")
    password = os.environ.get("WP_TEST_APP_PASSWORD", "")
    if (not re.fullmatch(r"[0-9]{1,5}", port) or not 1 <= int(port) <= 65535
            or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version)):
        raise SystemExit("A running disposable WordPress fixture is required.")
    if not username or not password:
        raise SystemExit("Missing disposable application-password credentials.")

    origin = f"http://127.0.0.1:{port}"
    auth = "Basic " + base64.b64encode(f"{username}:{password}".encode()).decode()
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect)
    observed_version = live_wordpress_version(opener, origin, username, password)
    if observed_version != version:
        raise ValueError(f"WordPress fixture version mismatch: expected {version}, got {observed_version}.")
    index = get_json(opener, origin + "/?rest_route=/", "GET", auth)
    routes = index.get("routes")
    if not isinstance(routes, dict):
        raise ValueError("WordPress REST index has no route map.")
    families_file = Path(__file__).resolve().parents[1] / "resources/wordpress/rest-families.json"
    family_ids = {family["id"] for family in json.loads(families_file.read_text())["families"]}
    if family_ids != set(range(1, 50)):
        raise ValueError("The 49-family inventory is incomplete.")

    entries = {}
    for route, details in sorted(routes.items()):
        concrete = sample_route(route)
        options = get_json(opener, origin + "/?rest_route=" + concrete, "OPTIONS", auth)
        for key in ("namespace", "methods", "endpoints"):
            if options.get(key) != details.get(key):
                raise ValueError(f"REST index and OPTIONS disagree about {key}: {route}")
        entries[route] = normalize({
            "family_id": family_for_route(route),
            "namespace": details.get("namespace"),
            "methods": details.get("methods"),
            "endpoints": options.get("endpoints"),
            "schema": options.get("schema"),
            "sample_route": concrete,
        }, origin)

    family_counts = Counter(entry["family_id"] for entry in entries.values())
    manifest = {
        "wordpress_version": version,
        "fixture": "stock WordPress, no plugins; authenticated administrator",
        "route_count": len(entries),
        "schema_count": sum(isinstance(entry["schema"], dict) for entry in entries.values()),
        "discovery_route_count": family_counts.get(0, 0),
        "family_route_counts": {
            str(family_id): family_counts.get(family_id, 0)
            for family_id in sorted(family_ids)
        },
        "routes": entries,
    }
    write_snapshot(Path(sys.argv[1]), json.dumps(manifest, sort_keys=True, indent=2, ensure_ascii=False) + "\n")
    print(f"Exported {manifest['route_count']} REST contracts with {manifest['schema_count']} schemas.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
