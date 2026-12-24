"""Read-only acceptance checks for the two local KramKit fixture stores."""
import hashlib
import html
import json
import re
import socket
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, ProxyHandler, Request, build_opener


class Direct(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


client = build_opener(ProxyHandler({}), Direct())


def fetch(path, status=200, headers=None, payload=None, method=None):
    req = Request(base + path, data=payload, headers=headers or {}, method=method)
    try:
        res = client.open(req, timeout=30)
    except HTTPError as err:
        res = err
    with res:
        assert res.status == status, (req.full_url, status, res.status)
        return res.headers, res.read().decode()


def page(path, canonical, title=None, robots="INDEX,FOLLOW", links=3):
    _, body = fetch(path)
    actual = [html.unescape(url) for url in re.findall(r'rel="canonical" href="([^"]+)"', body)]
    assert actual == ([base + canonical] if canonical is not None else []), (path, actual)
    assert re.findall(r'name="robots" content="([^"]+)"', body) == [robots], path
    if title:
        assert '<title>' + title + '</title>' in html.unescape(body), (path, title)
    assert body.count('hreflang="') == links, path
    if links:
        assert 'hreflang="en-GB" href="http://local.magento2:8185/' in body
        assert 'hreflang="en-US" href="http://local.magento2:8184/' in body
    return body


def node(body, kind):
    scripts = re.findall(r'<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>', body, re.S)
    matches = [obj for text in scripts for obj in json.loads(text).get('@graph', []) if obj['@type'] == kind]
    assert len(matches) == 1, kind
    return matches[0]


def check():
    trail = 'kramkit-trail.html'
    product = 'kramkit-trail-amber-narrow.html'
    page('', '', 'Welcome to ' + theme)
    cms = 'privacy-policy-cookie-restriction-mode'
    page(cms, cms, 'Read Privacy and Cookie Policy at ' + theme)
    found = []
    for num in (1, 2):
        suffix = '' if num == 1 else '?p=2'
        title = 'Shop KramKit Trail' + ('' if num == 1 else ' (Page 2)') + ' — ' + theme
        body = page(trail + '?p=' + str(num), trail + suffix, title, links=3 if num == 1 else 0)
        assert 'Collection KramKit Trail' in body
        assert body.count('rel="prev"') == num - 1 and body.count('rel="next"') == 2 - num
        assert node(body, 'FAQPage')['mainEntity'][0]['name'] == 'Where to buy?'
        assert 'At KramKit &amp; partners.' in body
        cards = set(re.findall(r'href="' + re.escape(base) + r'kramkit-trail-([^"]+)\.html"', body))
        assert len(cards) == 6, cards
        found.append(cards)
    assert not found[0] & found[1] and 'amber-narrow' in found[0] and 'emerald-narrow' in found[1]
    body = page(product + '?utm_source=test', product)
    assert body.count('og:title') == 1 and 'Choose KramKit Trail Amber Narrow' in body
    obj = node(body, 'Product')
    assert obj['sku'] == 'kk-fixture-trail-amber-narrow'
    assert obj['offers']['price'] == 15 and obj['offers']['priceCurrency'] == 'EUR'
    assert obj['offers']['availability'].endswith('/InStock')
    assert 'itemid="' + obj['@id'] + '"' in body
    variants = 'kkvariantmatrix-diagonal.html'
    group = node(page(variants, variants), 'ProductGroup')
    assert len(group['hasVariant']) >= 2 and group['variesBy']
    hidden = 'NOINDEX,FOLLOW'
    page('kkvariantmatrix.html', trail, 'Test variants', hidden, 0)
    page(trail + '?kk_tone=4,5', trail + '?kk_tone=4%2C5', 'KramKit Trail • Amber, Blue', hidden, 0)
    page(trail + '?kk_tone=4&kk_fit=14', trail + '?kk_fit=14&kk_tone=4', robots=hidden, links=0)
    page('catalogsearch/result/?q=KramKit', None, robots=hidden, links=0)
    for slug, code in (('kk-old', 301), ('kk-temp', 302)):
        assert fetch(slug, code, method='HEAD')[0]['Location'] == '/' + trail
    for section, slug in (('categories', trail), ('products', product), ('pages', cms)):
        assert base + slug in fetch('kramkitseo/map/index?section=' + section)[1], section
    manifest = json.loads(fetch('.well-known/llms-manifest.json')[1])
    assert manifest['store'] == store and len(manifest['documents']) == 2
    for entry in manifest['documents']:
        assert entry['url'].startswith(base)
        slug = entry['url'][len(base):]
        headers, text = fetch(slug)
        assert entry['sha256'] == hashlib.sha256(text.encode()).hexdigest()
        assert base + product in text
        fetch(slug, 304, {'If-None-Match': headers['ETag']})
    query = """{
      kramkitSeo(entity: PRODUCT, id: 1) { title heading canonical alternates { language url } }
      kramkitSeoSitemap(section: CATEGORIES) { items { url } }
      missing: kramkitSeo(entity: PRODUCT, id: 99999999) { title }
    }"""
    raw = fetch('graphql', headers={'Store': store, 'Content-Type': 'application/json'},
                payload=json.dumps({'query': query}).encode())[1]
    reply = json.loads(raw)
    assert 'errors' not in reply, reply.get('errors')
    data = reply['data']
    meta = data['kramkitSeo']
    assert meta['canonical'] == base + product and meta['title'].endswith(theme)
    assert len(meta['alternates']) == 3 and data['missing'] is None
    assert {'url': base + trail} in data['kramkitSeoSitemap']['items']
    print(theme, 'passed storefront, pagination, JSON-LD, redirects, maps, LLMS and GraphQL')


if __name__ == '__main__':
    if not __debug__ or socket.gethostbyname('local.magento2') != '127.0.0.1':
        raise SystemExit('Use the local fixture with assertions enabled.')
    for port, store, theme in [(8184, 'default', 'Hyvä'), (8185, 'luma', 'Luma')]:
        base = f'http://local.magento2:{port}/'
        check()
