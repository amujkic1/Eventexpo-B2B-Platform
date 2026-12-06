"""Local HTTP checks for company event registration: the list, the Register button, messages and a race for the last place."""
from html.parser import HTMLParser
from pathlib import Path
import http.cookiejar
import json
import secrets
import subprocess
import threading
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(4)
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)
TITLE = 'Registration HTTP ' + TOKEN


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print('PASS:', label)


def browser():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def request(client, url, data=None):
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.read().decode()


def login(user):
    client = browser()
    request(client, BASE + 'wp-login.php')
    request(client, BASE + 'wp-login.php', {'log': user, 'pwd': PASSWORD, 'testcookie': '1'})
    return client


class RegisterForms(HTMLParser):
    """The Register forms on a page, keyed by event ID."""
    def __init__(self, html):
        super().__init__()
        self.forms, self.current = {}, None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'form' and attrs.get('action', '').endswith('admin-post.php'):
            self.current = {'_action': attrs['action']}
        elif tag == 'input' and self.current is not None and attrs.get('name'):
            self.current[attrs['name']] = attrs.get('value', '')

    def handle_endtag(self, tag):
        if tag == 'form' and self.current is not None:
            if self.current.get('action') == 'b2b_register_event':
                self.forms[int(self.current['event_id'])] = self.current
            self.current = None


def register(client, form, **overrides):
    data = {k: v for k, v in form.items() if k != '_action'}
    data.update(overrides)
    return request(client, form['_action'], data)


fixture = php('''
if ( 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local tests only' ); }
$token = %s; $password = %s; $title = %s;
$ids = array( 'users' => array(), 'companies' => array() );
foreach ( array( 'one', 'two', 'three' ) as $name ) {
    $id = wp_insert_user( array( 'user_login' => 'ee-reghttp-' . $name . '-' . $token, 'user_email' => 'ee-reghttp-' . $name . '-' . $token . '@example.com', 'user_pass' => $password, 'role' => B2B_COMPANY_ROLE ) );
    update_user_meta( $id, 'account_status', 'approved' );
    update_user_meta( $id, 'company_name', 'Registration HTTP company ' . $name );
    $ids['users'][ $name ] = $id;
    $ids['companies'][] = b2b_create_company_after_registration( $id );
}
$admin = wp_insert_user( array( 'user_login' => 'ee-reghttp-admin-' . $token, 'user_email' => 'ee-reghttp-admin-' . $token . '@example.com', 'user_pass' => $password, 'role' => 'administrator' ) );
$ids['users']['admin'] = $admin;
$event = static function ( $suffix, $max, $deadline_days = 20 ) use ( $title ) {
    $start = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+30 days' );
    $id = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => $title . $suffix, 'post_content' => 'Detailed description' ) );
    b2b_save_event_details_meta( $id, array( 'short_description' => 'Summary', 'start_date' => $start->format( 'Y-m-d' ), 'start_time' => '09:00',
        'end_date' => $start->format( 'Y-m-d' ), 'end_time' => '17:00', 'deadline_date' => ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( $deadline_days . ' days' )->format( 'Y-m-d' ),
        'deadline_time' => '12:00', 'format' => 'in_person', 'location' => 'Hall', 'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina',
        'max_companies' => (string) $max, 'meetings_in_person' => true, 'meetings_online' => false ) );
    return $id;
};
$ids['open'] = $event( ' open', '' );
$ids['last'] = $event( ' last place', 1 );
$ids['closed'] = $event( ' closed', '', -1 );
$ids['open_url'] = get_permalink( $ids['open'] );
$ids['list'] = b2b_page_url( 'b2b_events', 'events' );
$ids['login'] = um_get_core_page( 'login' );
echo wp_json_encode( $ids );
''' % tuple(json.dumps(v) for v in (TOKEN, PASSWORD, TITLE)))


def rows(event_id):
    return php('global $wpdb; echo wp_json_encode( $wpdb->get_results( $wpdb->prepare( "SELECT company_id, user_id, status FROM " . b2b_company_registration_table() . " WHERE event_id = %%d", %d ), ARRAY_A ) );' % event_id)


try:
    status, url, _ = request(browser(), fixture['list'])
    check(url.startswith(fixture['login']) and urllib.parse.quote(fixture['list'], safe='') in url, 'guests opening the event list are sent to log in')

    one = login('ee-reghttp-one-' + TOKEN)
    status, _, html = request(one, fixture['list'] + '?from=&event_type=')
    forms = RegisterForms(html).forms
    check(status == 200 and '>Events</a>' in html and TITLE + ' open' in html and fixture['open'] in forms and fixture['last'] in forms
          and fixture['closed'] not in forms and 'Closed' in html, 'companies see Events in the menu and a Register button on open events only')

    status, url, html = register(one, forms[fixture['open']])
    check(status == 200 and url.startswith(fixture['list']) and 'b2b_registration=registered' in url
          and 'Your company is registered for this event.' in html and fixture['open'] not in RegisterForms(html).forms,
          'Register returns to the list with a confirmation, and the event now shows Registered')
    check([{'company_id': str(fixture['companies'][0]), 'user_id': str(fixture['users']['one']), 'status': 'active'}] == rows(fixture['open']),
          'the registration records the company and the user who registered')
    status, url, html = register(one, forms[fixture['open']])
    check('Your company is already registered for this event.' in html and 1 == len(rows(fixture['open'])), 'submitting the same form again is refused')
    status, url, html = register(one, forms[fixture['open']], b2b_register_nonce='invalid')
    check('Registration is temporarily unavailable.' in html and 1 == len(rows(fixture['open'])), 'a forged request without a valid nonce does nothing')

    status, _, html = request(one, fixture['open_url'])
    check('Your company is registered for this event.' in html and 'You are registered' in html and 'Cancel registration' in html, 'the event page shows the company is registered, with Cancel registration')
    status, url, _ = request(browser(), BASE + 'wp-admin/admin-post.php', {'action': 'b2b_register_event', 'event_id': fixture['open']})
    check(url.startswith(fixture['login']), 'a guest posting the form is sent to log in')

    # Two companies submit for the last place at the same moment.
    two, three = login('ee-reghttp-two-' + TOKEN), login('ee-reghttp-three-' + TOKEN)
    racers = [(client, RegisterForms(request(client, fixture['list'])[2]).forms[fixture['last']]) for client in (two, three)]
    results = [None, None]
    threads = [threading.Thread(target=lambda i=i: results.__setitem__(i, register(*racers[i]))) for i in range(2)]
    for thread in threads:
        thread.start()
    for thread in threads:
        thread.join()
    outcomes = sorted('registered' if 'b2b_registration=registered' in url else 'full' if 'b2b_registration=event_full' in url else url for _, url, _ in results)
    check(['full', 'registered'] == outcomes and 1 == len(rows(fixture['last'])), 'two companies racing for the last place produce exactly one registration')
    status, _, html = request(one, fixture['list'])
    check(fixture['last'] not in RegisterForms(html).forms and 'Full' in html, 'a full event shows Full instead of Register')

    admin = login('ee-reghttp-admin-' + TOKEN)
    status, _, html = request(admin, fixture['open_url'])
    check('Registered companies' in html and 'Administrators cannot register.' in html and not RegisterForms(html).forms,
          'administrators see the number of registered companies and no Register button')
finally:
    php('''
    require_once ABSPATH . 'wp-admin/includes/user.php';
    global $wpdb; $ids = json_decode( %s, true );
    foreach ( array( 'open', 'last', 'closed' ) as $key ) {
        $wpdb->delete( b2b_company_registration_table(), array( 'event_id' => $ids[ $key ] ), array( '%%d' ) );
        wp_delete_post( $ids[ $key ], true );
    }
    foreach ( $ids['companies'] as $id ) { wp_delete_post( $id, true ); }
    foreach ( $ids['users'] as $id ) { wp_delete_user( $id ); }
    echo 'null';
    ''' % json.dumps(json.dumps(fixture)))
