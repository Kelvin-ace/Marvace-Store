"""Print a bounded structural inventory from a supplied public WordPress export."""
import json
import sys
import xml.etree.ElementTree as ET

if len(sys.argv) != 3:
    raise SystemExit("Usage: python scripts/inspect-elementor.py <export.xml> <page-slug>")

root = ET.parse(sys.argv[1]).getroot()
ns = {"wp": "http://wordpress.org/export/1.2/"}
page = next((item for item in root.findall(".//item") if item.findtext("wp:post_type", "", ns) == "page" and item.findtext("wp:post_name", "", ns) == sys.argv[2]), None)
if page is None:
    raise SystemExit("Page not found")
meta = {m.findtext("wp:meta_key", "", ns): m.findtext("wp:meta_value", "", ns) for m in page.findall("wp:postmeta", ns)}
nodes = json.loads(meta.get("_elementor_data", "[]"))
print(f"Page: {page.findtext('title')} ({sys.argv[2]})")

def walk(items, depth=0):
    for item in items:
        kind = item.get("widgetType") or item.get("elType") or "unknown"
        settings = item.get("settings") or {}
        details = []
        for key in ("title", "text", "editor", "background_image", "image", "hosted_url", "url", "_title"):
            value = settings.get(key)
            if value:
                raw = value.get("url", "") if isinstance(value, dict) else str(value)
                details.append(f"{key}={raw[:100]!r}")
        print("  " * depth + kind + (" " + " ".join(details) if details else ""))
        if kind == "reycore-cover-split":
            print("  " * (depth + 1) + "settings: " + ", ".join(sorted(settings.keys())))
            for index, slide in enumerate(settings.get("items") or [], 1):
                print("  " * (depth + 1) + f"slide {index}: label={slide.get('label')!r} title={slide.get('title')!r} subtitle={slide.get('subtitle')!r} image={(slide.get('image') or {}).get('url')!r} button={(slide.get('button_url') or {}).get('url')!r}")
            for key in ("main_background_video_link", "main_background_video_fallback", "main_background_image", "main_title", "main_subtitle"):
                print("  " * (depth + 1) + f"{key}={str(settings.get(key))[:250]}")
            for key, value in settings.items():
                if isinstance(value, list) and key != "items":
                    print("  " * (depth + 1) + f"{key}: {json.dumps(value, ensure_ascii=False)[:1000]}")
        walk(item.get("elements") or [], depth + 1)

walk(nodes)
