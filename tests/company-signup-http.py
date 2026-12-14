"""Local HTTP checks for company signup (PRD §4.2): the real UM form, activation, duplicates and a race."""
from pathlib import Path
import http.cookiejar
import json
import re
import secrets
import subprocess
import threading
import time
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080'
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)
TERMS = 'I accept the terms of use and privacy policy'
emails = []


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print('PASS:', label)


def browser():
    jar = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)), jar


def logged_in(jar):
    return any(cookie.name.startswith('wordpress_logged_in') for cookie in jar)


def prepare(tax_id, **overrides):
    """Open the signup page and build a filled submission; UM rejects posts made too quickly."""
    client, jar = browser()
    html = client.open(BASE + '/register-company/').read().decode()
    form = next(form for form in re.findall(r'<form[^>]*>(.*?)</form>', html, re.S) if 'name="form_id"' in form)
    data = {}
    for tag in re.findall(r'<input[^>]*>', form):
        name, kind = re.search(r'name="([^"]+)"', tag), re.search(r'type="([^"]+)"', tag)
        if name and not (kind and kind.group(1) in ('checkbox', 'radio', 'submit')):
            value = re.search(r'value="([^"]*)"', tag)
            data[name.group(1)] = value.group(1) if value else ''
    tag = secrets.token_hex(4)
    email = f'ee-signup-http-{tag}@example.com'
    emails.append(email)
    values = dict(company_name=f'HTTP signup {tag}', company_tax_id=tax_id, company_industry=INDUSTRY,
                  country='Bosnia and Herzegovina', company_city='Sarajevo', company_website='https://example.com',
                  company_description='HTTP fixture', first_name='Http', last_name='Signup' + tag,
                  user_email=email, phone_number='+38761123456', user_password=PASSWORD)
    values.update(overrides)
    form_id = data['form_id']
    for key, value in values.items():
        data[f'{key}-{form_id}'] = value
    data[f'confirm_user_password-{form_id}'] = PASSWORD
    data[f'b2b_terms-{form_id}[]'] = TERMS
    return client, jar, urllib.parse.urlencode(data).encode(), email


def submit(prepared):
    client, _, body, _ = prepared
    response = client.open(urllib.request.Request(BASE + '/register-company/', data=body))
    html = response.read().decode()
    errors = [re.sub('<[^>]+>', '', e).strip() for e in re.findall(r'class="um-field-error"[^>]*>(.*?)</div>', html, re.S)]
    return response.geturl(), errors


def wp_login(email):
    client, jar = browser()
    client.open(BASE + '/wp-login.php')
    response = client.open(urllib.request.Request(BASE + '/wp-login.php', data=urllib.parse.urlencode(
        {'log': email, 'pwd': PASSWORD, 'wp-submit': 'Log In', 'testcookie': '1'}).encode()))
    return response, jar


INDUSTRY = php('echo json_encode( b2b_industry_options()[0] ?? "" );')
try:
    html = urllib.request.urlopen(BASE + '/register-company/').read().decode()
    labels = [re.sub('<[^>]+>', '', m).strip() for m in re.findall(r'class="um-field-label"[^>]*>.*?<label[^>]*>(.*?)</label>', html, re.S)]
    check(['Company name', 'Company ID / tax identification number', 'Industry', 'Country', 'City', 'Company website',
           'Company description', 'First name', 'Last name', 'Business email', 'Phone number', 'Password',
           'Confirm password', 'Terms and privacy'] == labels, 'the signup page shows the PRD fields in order')
    check('name="user_login' not in html, 'the signup page has no username field')

    tax_id = 'HTTP' + secrets.token_hex(5).upper()
    first = prepare(tax_id)
    time.sleep(3)
    url, errors = submit(first)
    check('message=checkmail' in url and not errors, 'a valid signup asks the company to activate by email')
    sent = urllib.request.urlopen(url).read().decode()
    check('Check your email' in sent and 'aria-current="step"' in sent and 'um-field-label' not in sent,
          'after signup the page shows the check-your-email steps instead of the form')
    created = php(f'$u = get_user_by( "email", {json.dumps(first[3])} ); $c = (int) get_user_meta( $u->ID, "company_id", true );'
                  'um_fetch_user( $u->ID ); echo json_encode( array( "roles" => $u->roles, "tax" => get_post_meta( $c, "tax_id", true ),'
                  '"activate" => UM()->permalinks()->activate_url() ) );')
    check(['company'] == created['roles'] and tax_id == created['tax'], 'the account has the company role and its company holds the tax ID')

    response, jar = wp_login(first[3])
    check(not logged_in(jar) and 'awaiting email verification' in response.read().decode(), 'login is refused before activation')
    client, jar = browser()
    response = client.open(created['activate'])
    check(not logged_in(jar) and 'awaiting administrator approval' in response.read().decode(), 'email verification queues administrator review without logging the company in')
    approved = php('$u=get_user_by("email",%s); wp_set_current_user(get_user_by("login","localadmin")->ID); $r=b2b_review_company_application(b2b_get_user_company_id($u->ID),"approve"); echo wp_json_encode(!is_wp_error($r));' % json.dumps(first[3]))
    check(approved, 'an administrator approves the verified company')
    response, jar = wp_login(first[3])
    check(logged_in(jar), 'an approved company logs in with its business email')

    later = prepare(tax_id.lower()[:4] + '-' + tax_id[4:])
    time.sleep(3)
    check(['A company with this company ID / tax number is already registered. Log in or contact EventExpo.'] == submit(later)[1],
          'the same tax ID with other spacing or case is refused')
    invalid = prepare('12', company_name='   ', company_website='ftp://example.com')
    time.sleep(3)
    check(['Company name is required.', 'Enter a company ID / tax number of 5 to 20 letters or digits.',
           'Enter a website address starting with http:// or https://.'] == submit(invalid)[1],
          'blank company names, short tax IDs and non-web addresses are refused')

    race_tax = 'RACE' + secrets.token_hex(5).upper()
    racers = [prepare(race_tax), prepare(race_tax)]
    time.sleep(3)
    results = [None, None]
    threads = [threading.Thread(target=lambda i=i: results.__setitem__(i, submit(racers[i]))) for i in range(2)]
    for thread in threads:
        thread.start()
    for thread in threads:
        thread.join()
    companies = php(f'echo json_encode( count( get_posts( array( "post_type" => "company", "post_status" => "any", "fields" => "ids",'
                    f'"meta_key" => "tax_id", "meta_value" => {json.dumps(race_tax)} ) ) ) );')
    check(1 == companies and 1 == sum(1 for _, errors in results if not errors),
          'two simultaneous signups with one tax ID create exactly one company')
finally:
    php('require_once ABSPATH . "wp-admin/includes/user.php";'
        f'foreach ( {json.dumps(emails)} as $email ) {{ $u = get_user_by( "email", $email ); if ( ! $u ) {{ continue; }}'
        '$c = (int) get_user_meta( $u->ID, "company_id", true ); if ( $c && "company" === get_post_type( $c ) ) { wp_delete_post( $c, true ); }'
        'wp_delete_user( $u->ID ); } echo "null";')
