"""Offline Edge test, using the actual sampler markup and a controlled report response."""
import json
import subprocess
from pathlib import Path
from playwright.sync_api import expect, sync_playwright


def verify():
    here = Path(__file__).resolve().parent
    html = json.loads(subprocess.check_output(["php", str(here / "links1201-probes.php"), "--ui"]))
    def report(run, content, count):
        return (f'<section data-llq-links-run="{run}">{content}'
                f'<nav>目录分页 {count}</nav></section>')

    with sync_playwright() as api:
        browser = api.chromium.launch(channel="msedge", headless=True, chromium_sandbox=True)
        context = browser.new_context(offline=True)
        page = context.new_page()
        errors, requests = [], []
        page.on("pageerror", lambda error: errors.append(str(error)))
        page.on("request", lambda request: requests.append(request.url))
        page.set_default_timeout(3500)
        page.set_content(report("current", html["before"], 0))
        page.evaluate("""([updated,changed]) => {
            window.calls = [];
            window.fetch = async (url,opts) => {
                const stage = opts.method || 'GET';
                calls.push([stage, url]);
                if(stage === 'POST') return {ok:true, json:async()=>({success:true, data:{
                    url:'https://example.test/catalog/?llq_pg=2',count:8,canonical:false,
                    fresh:false,sampled:'05-10 15:26:01',evidence:'缺少回源证据',note:'提示 <b>原文</b>'
                }})};
                if (opts.redirect !== 'error' || opts.mode !== 'same-origin') throw Error('scope');
                return {ok:true, text:async()=>window.changed?changed:updated};
            };
        }""", [report("current", html["after"], 1), report("other", html["before"], 0)])
        page.add_script_tag(path=here.parent / "local-search-seo/assets/audit.js")
        page.locator("[data-entry-start]").click()
        expect(page.locator("nav")).to_have_text("目录分页 1")
        expect(page.locator("ol")).to_contain_text("缺少回源证据")
        expect(page.locator("ol")).to_contain_text("05-10 15:26:01")
        expect(page.locator("ol b")).to_have_count(0)
        expect(page.locator("[role=status]")).to_be_focused()
        assert page.locator("ol a").evaluate("a=>new URL(a.href).searchParams.get('target')") == "https://example.test/catalog/?llq_pg=2"
        assert page.evaluate("calls.length === 2 && calls[1][1].includes('pg=2')")
        page.evaluate("window.changed=true")
        page.locator("[data-llq-links] button[type=submit]").click()
        expect(page.locator("[data-link-results]")).to_be_visible()
        expect(page.locator("[role=status]")).to_contain_text("尚未更新")
        expect(page.locator("nav")).to_have_text("目录分页 1")
        assert page.evaluate("calls.map(c=>c[0])") == ["POST", "GET", "POST", "GET"]
        assert not errors and not requests, (errors, requests)
        browser.close()
        print("Entry UI passed: counts, focus, timestamp, evidence, escaped text, recheck, paging, rebind, changed run, no external calls.")


if __name__ == "__main__":
    verify()
