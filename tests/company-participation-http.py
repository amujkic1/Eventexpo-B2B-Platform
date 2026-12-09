"""Local HTTP checks for Phase 4: my registrations, cancelling, participants and profiles, notifications and the admin CSV export."""
from html import unescape
from pathlib import Path
import http.cookiejar
import json
import re
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(4)
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)
TITLE = 'Participation HTTP ' + TOKEN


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
    return response.status, response.geturl(), response.read().decode('utf-8-sig'), response.headers


def login(user):
    client = browser()
    request(client, BASE + 'wp-login.php')
    request(client, BASE + 'wp-login.php', {'log': user, 'pwd': PASSWORD, 'testcookie': '1'})
    return client


def cancel_form(html):
    """The hidden fields of the first Cancel registration form on a page."""
    match = re.search(r'<form[^>]*data-ee-confirm[^>]*>(.*?)</form>', html, re.S)
    if not match:
        return None
    return {unescape(n): unescape(v) for n, v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', match.group(1))}


def bell(html):
    match = re.search(r'class="ee-bell-count"[^>]*>([^<]+)<', html)
    return match.group(1) if match else '0'


fixture = php('''
if ( 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local tests only' ); }
$token = %s; $password = %s; $title = %s;
add_filter( 'pre_wp_mail', '__return_true' );
$ids = array( 'users' => array(), 'companies' => array() );
foreach ( array( 'alpha', 'beta', 'gamma' ) as $name ) {
    $id = wp_insert_user( array( 'user_login' => 'ee-parthttp-' . $name . '-' . $token, 'user_email' => 'ee-parthttp-' . $name . '-' . $token . '@example.com', 'user_pass' => $password, 'role' => B2B_COMPANY_ROLE ) );
    update_user_meta( $id, 'account_status', 'approved' );
    update_user_meta( $id, 'company_name', 'Participation ' . $name . ' ' . $token );
    $ids['users'][ $name ] = $id;
    $company = b2b_create_company_after_registration( $id );
    update_post_meta( $company, 'tax_id', 'TAX-' . $name . '-' . $token );
    $ids['companies'][ $name ] = $company;
}
$ids['users']['admin'] = wp_insert_user( array( 'user_login' => 'ee-parthttp-admin-' . $token, 'user_email' => 'ee-parthttp-admin-' . $token . '@example.com', 'user_pass' => $password, 'role' => 'administrator' ) );
$start = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+30 days' );
$event = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Detailed description' ) );
b2b_save_event_details_meta( $event, array( 'short_description' => 'Summary', 'start_date' => $start->format( 'Y-m-d' ), 'start_time' => '09:00',
    'end_date' => $start->format( 'Y-m-d' ), 'end_time' => '17:00', 'deadline_date' => $start->modify( '-2 days' )->format( 'Y-m-d' ),
    'deadline_time' => '12:00', 'format' => 'in_person', 'location' => 'Hall', 'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina',
    'max_companies' => '', 'meetings_in_person' => true, 'meetings_online' => false ) );
foreach ( array( 'alpha', 'beta' ) as $name ) { b2b_register_company_for_event( $ids['users'][ $name ], $event ); }
// A formula-like company name checks the CSV escaping end to end.
wp_update_post( array( 'ID' => $ids['companies']['beta'], 'post_title' => '=Participation beta ' . $token ) );
$ids['event'] = $event;
$ids['event_url'] = get_permalink( $event );
$ids['participants_url'] = b2b_event_participants_url( $event );
$ids['mine'] = b2b_page_url( 'b2b_my_registrations', 'my-registrations' );
$ids['notifications'] = b2b_page_url( 'b2b_notifications', 'notifications' );
$ids['manage'] = b2b_get_manage_event_url( $event );
$ids['login'] = um_get_core_page( 'login' );
echo wp_json_encode( $ids );
''' % tuple(json.dumps(v) for v in (TOKEN, PASSWORD, TITLE)))

participant = lambda name: fixture['event_url'] + ('&' if '?' in fixture['event_url'] else '?') + 'participant=' + str(fixture['companies'][name])


def status_of(name):
    return php('global $wpdb; echo wp_json_encode( $wpdb->get_var( $wpdb->prepare( "SELECT status FROM " . b2b_company_registration_table() . " WHERE event_id = %%d AND company_id = %%d", %d, %d ) ) );'
               % (fixture['event'], fixture['companies'][name]))


try:
    for key in ('mine', 'notifications'):
        _, url, _, _ = request(browser(), fixture[key])
        check(url.startswith(fixture['login']), 'guests opening %s are sent to log in' % key)

    alpha, beta, gamma = (login('ee-parthttp-%s-%s' % (n, TOKEN)) for n in ('alpha', 'beta', 'gamma'))

    # My registrations and the bell.
    status, _, html, _ = request(alpha, fixture['mine'])
    check(status == 200 and '>My registrations</a>' in html and TITLE in html and cancel_form(html), 'My registrations lists the event with a Cancel button')
    check(bell(html) == '1', 'the bell shows one unread notification after registering')
    _, _, html, _ = request(gamma, fixture['mine'])
    check('ee-bell-count' not in html and TITLE not in html, 'a company without registrations sees no events and no unread count')

    # Participants and profiles.
    _, _, html, _ = request(alpha, fixture['event_url'])
    check('See participants' in html and 'id="ee-participants"' not in html and 'Participation beta' not in html,
          'the event page links a registered company to the participants instead of listing them')
    status, _, html, _ = request(alpha, fixture['participants_url'])
    check(status == 200 and 'id="ee-participants"' in html and 'Participation beta ' + TOKEN in html and 'Your company' in html,
          'a registered company sees the participant list on its own page')
    _, _, html, _ = request(gamma, fixture['event_url'])
    check('See participants' not in html and 'Participation beta' not in html, 'an unregistered company sees the event without the participants link')
    status, _, html, _ = request(gamma, fixture['participants_url'])
    check(status == 403 and 'id="ee-participants"' not in html and 'Participation beta' not in html, 'an unregistered company opening the participants page is refused')
    _, url, _, _ = request(browser(), fixture['participants_url'])
    check(url.startswith(fixture['login']), 'guests opening the participants page are sent to log in')
    _, _, html, _ = request(alpha, fixture['participants_url'] + '&participant_search=beta')
    check('Participation beta ' + TOKEN in html and 'Participation alpha ' + TOKEN + '</a>' not in html, 'the participant list searches by company name')

    status, _, html, _ = request(alpha, participant('beta'))
    check(status == 200 and '<h1>=Participation beta ' + TOKEN in html and 'TAX-beta' not in html and 'ee-parthttp-beta-' + TOKEN + '@' not in html,
          'a registered company opens a participant profile with business fields only')
    for client, name, label in ((gamma, 'beta', 'an unregistered company changing the URL'), (alpha, 'gamma', 'a profile of a company outside the event')):
        status, _, html, _ = request(client, participant(name))
        check(status == 404 and 'TAX-' not in html and '<h1>Participation' not in html, label + ' answers 404')
    _, url, _, _ = request(browser(), participant('beta'))
    check(url.startswith(fixture['login']), 'guests opening a profile are sent to log in')

    # Notifications.
    _, _, html, _ = request(alpha, fixture['notifications'])
    links = [unescape(h) for h in re.findall(r'href="([^"]*b2b_open_notification[^"]*)"', html)]
    check('Your company is registered for ' + TITLE in html and 'is-unread' in html and len(links) == 1, 'the notifications page lists the unread confirmation')
    status, _, _, _ = request(beta, links[0])
    check(bell(request(alpha, fixture['notifications'])[2]) == '1', 'another user cannot open or mark someone else\'s notification')
    _, url, html, _ = request(alpha, links[0])
    check(url.rstrip('/') == fixture['event_url'].rstrip('/') and bell(html) == '0', 'opening a notification marks it read and goes to the event')

    # Cancelling.
    form = cancel_form(request(alpha, fixture['mine'])[2])
    _, url, html, _ = request(beta, BASE + 'wp-admin/admin-post.php', form)
    check('b2b_registration=unavailable' in url and status_of('alpha') == 'active', 'another company posting the Cancel form does nothing')
    _, url, html, _ = request(alpha, BASE + 'wp-admin/admin-post.php', dict(form, b2b_cancel_nonce='invalid'))
    check(status_of('alpha') == 'active', 'a forged Cancel request without a valid nonce does nothing')
    _, url, html, _ = request(alpha, BASE + 'wp-admin/admin-post.php', form)
    check(url.startswith(fixture['mine']) and 'Your registration has been cancelled.' in html and status_of('alpha') == 'cancelled' and 'Cancelled by you' in html,
          'Cancel registration returns to My registrations with a confirmation')
    status, _, html, _ = request(alpha, participant('beta'))
    check(status == 404 and request(alpha, fixture['participants_url'])[0] == 403 and 'See participants' not in request(alpha, fixture['event_url'])[2],
          'after cancelling, the participant list and profiles are closed')

    # Administrators.
    admin = login('ee-parthttp-admin-' + TOKEN)
    _, _, html, _ = request(admin, fixture['manage'])
    export = unescape(re.search(r'href="([^"]*action=b2b_export_registrations[^"]*)"', html).group(1))
    company_panel = re.search(r'<section id="ee-companies".*?</section>', html, re.S).group(0)
    check('Registered companies' in html and 'Participation beta ' + TOKEN in company_panel and 'Participation alpha ' + TOKEN not in company_panel,
          'administrators see the active registered companies in the event workspace')
    _, _, html, _ = request(admin, fixture['manage'] + ('&' if '?' in fixture['manage'] else '?') + 'company_status=cancelled')
    company_panel = re.search(r'<section id="ee-companies".*?</section>', html, re.S).group(0)
    check('Participation alpha ' + TOKEN in company_panel and 'Participation beta ' + TOKEN not in company_panel, 'the registered companies list filters cancelled registrations')
    status, _, body, headers = request(admin, export)
    check(status == 200 and headers.get('Content-Type', '').startswith('text/csv') and 'attachment' in headers.get('Content-Disposition', '')
          and body.startswith('Company,') and "'=Participation beta " + TOKEN in body and 'TAX-beta-' + TOKEN in body and 'Participation alpha' not in body,
          'administrators export the active registrations as CSV, with formula-like cells escaped')
    status, _, body, _ = request(beta, export)
    check(status == 403 and 'TAX-' not in body, 'a company opening the export link is refused')
finally:
    php('''
    require_once ABSPATH . 'wp-admin/includes/user.php';
    global $wpdb; $ids = json_decode( %s, true );
    $wpdb->delete( b2b_company_registration_table(), array( 'event_id' => $ids['event'] ), array( '%%d' ) );
    $wpdb->query( 'DELETE FROM ' . b2b_notification_table() . ' WHERE user_id IN (' . implode( ',', array_map( 'intval', $ids['users'] ) ) . ')' );
    wp_delete_post( $ids['event'], true );
    foreach ( $ids['companies'] as $id ) { wp_delete_post( $id, true ); }
    foreach ( $ids['users'] as $id ) { wp_delete_user( $id ); }
    echo 'null';
    ''' % json.dumps(json.dumps(fixture)))
