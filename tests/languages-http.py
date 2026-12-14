"""Local HTTP regressions for visitor/account language, signup, forms and caching."""
from html import unescape
from html.parser import HTMLParser
from pathlib import Path
import http.cookiejar
import json
import re
import secrets
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(6)
PASSWORD = 'Lang-' + secrets.token_hex(8)
SIGNUP_EMAIL = f'language-signup-{TOKEN}@example.test'
SIGNUP_BS_EMAIL = f'language-signup-bs-{TOKEN}@example.test'


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(ok, label):
    if not ok:
        raise AssertionError(label)
    print('PASS:', label)


def browser():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)), jar


def request(client, url, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.read().decode(), response.headers


class Forms(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.forms, self.current = [], None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'form':
            self.current = {'_action': attrs.get('action', '')}
        elif tag == 'input' and self.current is not None and attrs.get('name'):
            if attrs.get('type') not in ('submit', 'button', 'checkbox', 'radio', 'file'):
                self.current[attrs['name']] = attrs.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'form' and self.current is not None:
            self.forms.append(self.current)
            self.current = None


def switch(client, html, locale, **overrides):
    form = next(form for form in Forms(html).forms if form.get('action') == 'b2b_change_language')
    endpoint = form.pop('_action')
    return request(client, endpoint, dict(form, locale=locale, **overrides))


fixture = php('''
if ('local' !== wp_get_environment_type()) { throw new RuntimeException('Local tests only'); }
$user=wp_insert_user(array('user_login'=>%s,'user_email'=>%s,'user_pass'=>%s,'role'=>'company'));
update_user_meta($user,'locale','en_US'); update_user_meta($user,'company_name','Language HTTP');
$company=b2b_create_company_after_registration($user);
echo json_encode(array('user'=>$user,'company'=>$company,'profile'=>b2b_page_url('b2b_my_company','my-company'),'login'=>um_get_core_page('login'),'signup'=>um_get_core_page('register'),'reset'=>um_get_core_page('password-reset'),'industry'=>b2b_industry_options()[0],'pages'=>array('Događaji'=>b2b_page_url('b2b_events','events'),'Moje prijave'=>b2b_page_url('b2b_my_registrations','my-registrations'),'Moji sastanci'=>b2b_my_meetings_url(),'Obavijesti'=>b2b_page_url('b2b_notifications','notifications'))));
''' % tuple(json.dumps(value) for value in (f'language-http-{TOKEN}', f'language-http-{TOKEN}@example.test', PASSWORD)))
try:
    guest, jar = browser()
    status, _, html, headers = request(guest, BASE)
    check(status == 200 and 'lang="bs-BA"' in html and 'Kako funkcioniše' in html, 'visitors default to Bosnian')
    check('no-cache' in headers.get('Cache-Control', ''), 'localized landing pages disable shared caching')
    status, _, html, _ = switch(guest, html, 'en_US')
    check(status == 200 and 'lang="en-US"' in html and 'How it works' in html, 'visitor switch changes the page immediately')
    cookie = next(cookie for cookie in jar if cookie.name == 'b2b_language')
    check(cookie.value == 'en_US' and cookie.expires > time.time() + 360 * 86400 and cookie.has_nonstandard_attr('HttpOnly') and cookie.get_nonstandard_attr('SameSite') == 'Lax', 'visitor preference uses a one-year HTTP-only SameSite cookie')
    status, _, signup, _ = request(guest, fixture['signup'])
    check(status == 200 and 'Company name' in signup and 'Business email' in signup and 'lang="en-US"' in signup, 'signup follows visitor language')
    status, _, reset, _ = request(guest, fixture['reset'])
    check(status == 200 and 'ee-language-switcher' in reset and 'Reset your password' in reset, 'password reset includes the shared header and language control')
    status, _, _, _ = switch(guest, signup, 'de_DE')
    check(status == 400, 'unsupported language is refused')
    status, _, _, _ = switch(guest, signup, 'bs_BA', b2b_language_nonce='invalid')
    check(status == 403, 'language changes require a valid nonce')
    check(next(cookie for cookie in jar if cookie.name == 'b2b_language').value == 'en_US', 'invalid changes preserve the existing preference')

    # Real UM signup, including its timing/honeypot fields.
    _, _, signup, _ = request(guest, fixture['signup'])
    form = next(form for form in Forms(signup).forms if 'form_id' in form)
    form.pop('_action')
    form_id = form['form_id']
    values = dict(company_name='Language signup ' + TOKEN, company_tax_id='LANG' + TOKEN.upper(),
                  company_industry=fixture['industry'], country='Bosnia and Herzegovina', company_city='Sarajevo',
                  first_name='Language', last_name='Fixture', user_email=SIGNUP_EMAIL,
                  phone_number='+38761123456', user_password=PASSWORD, confirm_user_password=PASSWORD)
    form.update({f'{key}-{form_id}': value for key, value in values.items()})
    form[f'b2b_terms-{form_id}[]'] = 'I accept the terms of use and privacy policy'
    time.sleep(3)
    status, url, html, _ = request(guest, fixture['signup'], form)
    errors = [re.sub('<[^>]+>', '', value).strip() for value in re.findall(r'class="um-field-error"[^>]*>(.*?)</div>', html, re.S)]
    check(status == 200 and 'message=checkmail' in url and 'Check your email' in html, f'English visitor completes company signup: {errors}')
    locale = php('$u=get_user_by("email",%s); echo json_encode($u ? get_user_meta($u->ID,"locale",true) : null);' % json.dumps(SIGNUP_EMAIL))
    check(locale == 'en_US', 'HTTP signup carries the visitor preference into the new account')

    bosnian, _ = browser()
    _, _, bosnian_signup, _ = request(bosnian, fixture['signup'])
    bs_form = next(form for form in Forms(bosnian_signup).forms if 'form_id' in form)
    bs_form.pop('_action')
    bs_id = bs_form['form_id']
    bs_values = dict(values, user_email=SIGNUP_BS_EMAIL, company_tax_id='BS' + TOKEN.upper(), country='Bosna i Hercegovina')
    bs_form.update({f'{key}-{bs_id}': value for key, value in bs_values.items()})
    bs_form[f'b2b_terms-{bs_id}[]'] = 'I accept the terms of use and privacy policy'
    time.sleep(3)
    status, url, bs_html, _ = request(bosnian, fixture['signup'], bs_form)
    errors = [re.sub('<[^>]+>', '', value).strip() for value in re.findall(r'class="um-field-error"[^>]*>(.*?)</div>', bs_html, re.S)]
    check(status == 200 and 'message=checkmail' in url and 'Provjerite email' in bs_html, f'Bosnian visitor completes signup using localized country choices: {errors}')
    locale = php('$u=get_user_by("email",%s); echo json_encode($u ? get_user_meta($u->ID,"locale",true) : null);' % json.dumps(SIGNUP_BS_EMAIL))
    check(locale == 'bs_BA', 'Bosnian signup saves the default account language')

    company, company_jar = browser()
    request(company, BASE + 'wp-login.php')
    request(company, BASE + 'wp-login.php', {'log': f'language-http-{TOKEN}', 'pwd': PASSWORD, 'testcookie': '1'})
    status, _, html, _ = request(company, fixture['profile'])
    check(status == 200 and 'lang="en-US"' in html and 'My company' in html, 'account preference controls authenticated pages')
    status, _, html, _ = switch(company, html, 'bs_BA')
    check(status == 200 and 'lang="bs-BA"' in html and 'Moja kompanija' in html, 'company switches immediately to Bosnian')
    check(php('echo json_encode(get_user_meta(%d,"locale",true));' % fixture['user']) == 'bs_BA', 'company language is saved in the account')
    for heading, page in fixture['pages'].items():
        status, _, page_html, _ = request(company, page)
        check(status == 200 and 'lang="bs-BA"' in page_html and heading in page_html, 'Bosnian app page loads: ' + heading)
    logout = next(unescape(url) for url in re.findall(r'href="([^"]+)"', html) if 'action=logout' in url)
    status, _, logged_out, _ = request(company, logout)
    check(status == 200 and 'lang="bs-BA"' in logged_out, 'language remains Bosnian after logout')
    fresh, _ = browser()
    request(fresh, BASE + 'wp-login.php')
    request(fresh, BASE + 'wp-login.php', {'log': f'language-http-{TOKEN}', 'pwd': PASSWORD, 'testcookie': '1'})
    status, _, html, _ = request(fresh, fixture['profile'])
    check(status == 200 and 'lang="bs-BA"' in html, 'account language follows a login from another browser')
    form = next(form for form in Forms(html).forms if 'b2b_company_nonce' in form)
    form.pop('_action')
    form.update(b2b_locale='en_US', company_name='Language HTTP')
    status, _, html, _ = request(fresh, fixture['profile'], form)
    check(status == 200 and 'lang="en-US"' in html and 'Company profile updated successfully.' in html, 'profile language changes before document rendering')
finally:
    php('''
require_once ABSPATH.'wp-admin/includes/user.php';
$ids=array(%d); foreach(array(%s,%s) as $email){$signup=get_user_by('email',$email); if($signup){$ids[]=$signup->ID;}}
global $wpdb;
foreach($ids as $id){$company=b2b_get_user_company_id($id); $wpdb->delete(b2b_notification_table(),array('user_id'=>$id)); wp_delete_user($id); if($company){wp_delete_post($company,true);}}
echo json_encode(true);
''' % (fixture['user'], json.dumps(SIGNUP_EMAIL), json.dumps(SIGNUP_BS_EMAIL)))
