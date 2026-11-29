import re
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright

BASE_URL = "https://portal.kos-designs.com"
OUT_DIR = "docs/screenshots"

# Add any explicit paths you definitely want captured (e.g., "/invoices", "/time", "/settings")
EXPLICIT_PATHS = [
    "/",
]

def slugify(url_or_label: str) -> str:
    parsed = urlparse(url_or_label)
    path = parsed.path.strip("/") or "dashboard"
    if parsed.query:
        path += "_" + parsed.query
    return re.sub(r"[^a-zA-Z0-9_-]+", "_", path).strip("_").lower()

with sync_playwright() as p:
    context = p.chromium.launch_persistent_context(
        user_data_dir="./.playwright-auth",
        headless=False,
        viewport={"width": 1440, "height": 900},
        channel="chrome",
    )

    page = context.new_page()
    page.goto(BASE_URL, wait_until="domcontentloaded")

    print("\n👉 Verify you are logged in and the dashboard is visible in Chrome.")
    input("👉 Press ENTER here to auto-discover and capture all pages... ")

    page = context.pages[-1]
    page.bring_to_front()
    page.wait_for_timeout(1500)

    # Auto-discover all internal navigation links on the portal
    discovered_urls = set()
    for path in EXPLICIT_PATHS:
        discovered_urls.add(BASE_URL.rstrip("/") + path)

    hrefs = page.eval_on_selector_all(
        "a[href]",
        "els => els.map(e => e.href)"
    )
    for href in hrefs:
        parsed = urlparse(href)
        if parsed.netloc == urlparse(BASE_URL).netloc and "logout" not in href.lower():
            clean_url = f"{parsed.scheme}://{parsed.netloc}{parsed.path}"
            if parsed.query:
                clean_url += f"?{parsed.query}"
            discovered_urls.add(clean_url)

    print(f"\nFound {len(discovered_urls)} route(s) to capture:")
    for url in sorted(discovered_urls):
        print(f"  - {url}")

    # Capture each route
    for url in sorted(discovered_urls):
        filename = f"{OUT_DIR}/{slugify(url)}.png"
        print(f"\nCapturing {url} ...")
        page.goto(url, wait_until="networkidle")
        page.wait_for_timeout(1500)
        page.screenshot(path=filename, full_page=True)
        print(f"  ✅ Saved {filename}")

    # Also capture any client-side tabs (role="tab" or [data-tab]) on the main dashboard
    page.goto(BASE_URL, wait_until="networkidle")
    page.wait_for_timeout(1000)
    tabs = page.locator('[role="tab"], [data-tab], .nav-tabs a, .tab-btn')
    tab_count = tabs.count()
    if tab_count > 0:
        print(f"\nFound {tab_count} UI tab(s) on main page...")
        for i in range(tab_count):
            tab = tabs.nth(i)
            label = (tab.inner_text() or f"tab_{i+1}").strip()
            if not tab.is_visible() or "logout" in label.lower():
                continue
            tab.click()
            page.wait_for_timeout(1200)
            tab_file = f"{OUT_DIR}/tab_{slugify(label)}.png"
            page.screenshot(path=tab_file, full_page=True)
            print(f"  ✅ Saved {tab_file}")

    context.close()
    print("\n🎉 All screenshots captured!")
