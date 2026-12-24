"""Read-only checks with the optional advanced store and bilingual FAQ fixtures enabled."""
import gzip
import html
import json
import re
import socket
from urllib.parse import quote
from urllib.request import Request

import Storefront as shop


def graph(html_text):
    data = []
    for raw in re.findall(r'<script[^>]*type="application/ld\+json"[^>]*>(.*?)</script>', html_text, re.S):
        item = json.loads(raw)
        data.extend(item.get('@graph', [item]))
    return data


def check(store, question, answer):
    base = shop.base
    product = 'kramkit-trail-amber-narrow.html'
    category = 'kramkit-trail.html'
    docs = [base + 'llms.txt', base + 'llms-full.txt']
    groups = []
    for page in [1, 2]:
        headers, body = shop.fetch(category + '?p=' + str(page))
        assert all('<' + url + '>' in headers.get('Link', '') for url in docs), headers.get('Link')
        nodes = graph(body)
        kinds = [node['@type'] for node in nodes]
        assert kinds.count('FAQPage') == 1 and kinds.count('BreadcrumbList') == 1, kinds
        assert [n['url'] for n in nodes if n['@type'] == 'Dataset'] == docs
        listing = shop.node(body, 'CollectionPage')['mainEntity']['itemListElement']
        cards = set(re.findall(r'href="(' + re.escape(base) + r'kramkit-trail-[^"]+\.html)"', body))
        assert len(cards) == 6 and cards == {row['url'] for row in listing}, (cards, listing)
        groups.append(cards)
        assert question in body and answer in body and 'Where to buy?' not in body
    assert groups[0].isdisjoint(groups[1])
    _, body = shop.fetch(product)
    assert 'property="fb:app_id" content="12345678"' in body and 'data-kramkit-seo-actions' in body
    offer = shop.node(body, 'Product')['offers']
    assert offer['shippingDetails']['shippingRate']['value'] == 5
    assert offer['hasMerchantReturnPolicy']['merchantReturnDays'] == 14
    api = json.loads(shop.fetch('rest/' + store + '/V1/kramkit-seo/faq/category/3')[1])
    assert api[0]['question'] == question and api[0]['answer'] == answer
    assert question in html.unescape(shop.fetch('kramkitseo/faq/index?q=' + quote(question))[1])
    query = '''{
      products(filter:{sku:{eq:"kk-fixture-trail-amber-narrow"}}){
        items{kramkit_seo {title canonical questions {question} json_ld social {name value}}}}
      categoryList(filters:{ids:{eq:"3"}}){kramkit_seo {title canonical}}
      cmsPage(identifier:"privacy-policy-cookie-restriction-mode"){kramkit_seo {title canonical}}
      kramkitSeoFaq {questions {question_id question answer answers {id text}} has_next}
      kramkitSeoDocuments
      kramkitSeoRoute(path:"/kramkit-trail.html"){title canonical}
      kramkitSeo(entity:CATEGORY,id:3,filters:[{code:"kk_tone",value:"4,5"}]){title robots canonical}
    }'''
    headers = {'Store': store, 'Content-Type': 'application/json'}
    result = json.loads(shop.fetch('graphql', headers=headers, payload=json.dumps({'query': query}).encode())[1])
    assert not result.get('errors'), result.get('errors')
    data = result['data']
    assert data['kramkitSeoDocuments'] == docs
    assert data['kramkitSeoRoute'] == data['categoryList'][0]['kramkit_seo']
    assert data['cmsPage']['kramkit_seo']['canonical'] == base + 'privacy-policy-cookie-restriction-mode'
    assert data['kramkitSeo']['robots'] == 'NOINDEX,FOLLOW'
    assert data['kramkitSeo']['title'].endswith('Amber, Blue')
    assert data['kramkitSeo']['canonical'] == base + category + '?kk_tone=4%2C5'
    assert data['kramkitSeoFaq']['questions'][0]['answer'] == answer
    info = data['products']['items'][0]['kramkit_seo']
    assert info['canonical'] == base + product and info['questions'][0]['question'] == question
    assert 'og:title' in {item['name'] for item in info['social']}
    assert any(n['@type'] == 'Product' and n['offers']['price'] == offer['price']
               for n in json.loads(info['json_ld'])['@graph'])
    with shop.client.open(Request(docs[0], headers={'Accept-Encoding': 'gzip'}), timeout=30) as response:
        assert response.headers.get('Content-Encoding') == 'gzip'
        assert gzip.decompress(response.read()).decode() == shop.fetch('llms.txt')[1]
        shop.fetch('llms.txt', status=304, headers={'If-None-Match': response.headers['ETag']})
    assert shop.fetch('kk-external', status=302)[0]['Location'] == 'https://example.org/seo'
    shop.fetch('kk-denied', status=404)
    print(store, 'passed FAQ, structured data, item lists, REST, GraphQL, LLMS and external target checks')


if __name__ == '__main__':
    if not __debug__ or socket.gethostbyname('local.magento2') != '127.0.0.1':
        raise SystemExit('Use the local fixture with assertions enabled.')
    for port, code, q, a in [
        (8184, 'default', 'How do I choose my width?', 'Check the width guide.'),
        (8185, 'luma', 'How do I choose a width?', 'Check the width chart.'),
    ]:
        shop.base = f'http://local.magento2:{port}/'
        check(code, q, a)
