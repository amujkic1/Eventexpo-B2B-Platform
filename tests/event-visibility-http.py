"""Local HTTP checks for event visibility and administration (PRD §4.4, §9.1)."""
from html.parser import HTMLParser
from pathlib import Path
import http.cookiejar
import json
import secrets
import subprocess
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
BASE = 'http://localhost:8080/'
TOKEN = secrets.token_hex(4)
PASSWORD = 'Fixture-pass-' + secrets.token_hex(4)
TITLE = 'Visibility Event ' + TOKEN


def php(code):
    result = subprocess.run([str(ROOT / 'local/wp.sh'), 'eval-file', '-'], cwd=ROOT,
                            input='<?php\n' + code, text=True, capture_output=True, check=True)
    return json.loads(result.stdout)


def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print('PASS:', label)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def browser(follow=True):
    handlers = [urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())]
    if not follow:
        handlers.append(NoRedirect())
    return urllib.request.build_opener(*handlers)


def request(client, url, data=None):
    if isinstance(data, list):
        data = [tuple(pair) for pair in data]
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = client.open(urllib.request.Request(url, data=body), timeout=30)
    except urllib.error.HTTPError as error:
        response = error
    return response.status, response.geturl(), response.headers.get('Location', ''), response.read().decode()


def login(user, redirect_to=''):
    client = browser()
    request(client, BASE + 'wp-login.php')
    status, url, _, html = request(client, BASE + 'wp-login.php', {'log': user, 'pwd': PASSWORD, 'testcookie': '1', 'redirect_to': redirect_to})
    return client, url, html


class Forms(HTMLParser):
    """Collect one form's fields, enough to replay the WP Admin edit form."""
    def __init__(self, html, marker):
        super().__init__()
        self.marker, self.fields, self.inside, self.found, self.textarea, self.select = marker, [], False, False, None, None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'form' and attrs.get('id') == self.marker:
            self.inside = True
        if not self.inside:
            return
        name = attrs.get('name')
        if tag == 'input' and name and attrs.get('type') not in ('submit', 'button', 'file', 'image'):
            if attrs.get('type') in ('checkbox', 'radio') and 'checked' not in attrs:
                return
            self.fields.append([name, attrs.get('value', '')])
        if tag == 'textarea' and name:
            self.textarea = [name, '']
            self.fields.append(self.textarea)
        if tag == 'select' and name:
            self.select = [name, '']
            self.fields.append(self.select)
        if tag == 'option' and self.select and 'selected' in attrs:
            self.select[1] = attrs.get('value', '')

    def handle_data(self, data):
        if self.textarea is not None:
            self.textarea[1] += data

    def handle_endtag(self, tag):
        if tag == 'form':
            self.inside = False
        if tag == 'textarea':
            self.textarea = None
        if tag == 'select':
            self.select = None


fixture = php('''
if ( 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Local tests only' ); }
$token = %s; $password = %s; $title = %s;
$user = static function ( $role ) use ( $token, $password ) {
    $id = wp_insert_user( array( 'user_login' => 'ee-vis-' . $role . '-' . $token, 'user_email' => 'ee-vis-' . $role . '-' . $token . '@example.com', 'user_pass' => $password, 'role' => $role ) );
    if ( is_wp_error( $id ) ) { throw new RuntimeException( 'Fixture user failed' ); }
    update_user_meta( $id, 'account_status', 'approved' );
    return $id;
};
$ids = array( 'company' => $user( B2B_COMPANY_ROLE ), 'subscriber' => $user( 'subscriber' ), 'admin' => $user( 'administrator' ) );
$type = (int) get_terms( array( 'taxonomy' => 'event_type', 'hide_empty' => false, 'number' => 1, 'fields' => 'ids' ) )[0];
$details = array( 'short_description' => 'Short summary ' . $token, 'start_date' => '2031-06-10', 'start_time' => '09:00', 'end_date' => '2031-06-11',
    'end_time' => '17:30', 'deadline_date' => '2031-06-01', 'deadline_time' => '23:59', 'format' => 'hybrid', 'location' => 'Expo hall',
    'city' => 'Sarajevo', 'country' => 'Bosnia and Herzegovina', 'max_companies' => '80', 'meetings_in_person' => true, 'meetings_online' => true );
$event = static function ( $status, $suffix ) use ( $title, $details, $type ) {
    $id = wp_insert_post( array( 'post_type' => 'event', 'post_status' => $status, 'post_title' => $title . $suffix, 'post_content' => 'Detailed description' ) );
    b2b_save_event_details_meta( $id, $details );
    wp_set_object_terms( $id, array( $type ), 'event_type' );
    return $id;
};
$ids['event'] = $event( 'publish', '' );
$ids['draft'] = $event( 'draft', ' draft' );
$ids['cancelled'] = $event( 'publish', ' cancelled' );
b2b_cancel_event( $ids['cancelled'] );
$ids['incomplete'] = wp_insert_post( array( 'post_type' => 'event', 'post_status' => 'draft', 'post_title' => $title . ' incomplete' ) );
foreach ( array( 'event', 'draft', 'cancelled' ) as $key ) { $ids[ $key . '_url' ] = get_permalink( $ids[ $key ] ); }
$ids['draft_url'] = add_query_arg( array( 'post_type' => 'event', 'p' => $ids['draft'] ), home_url( '/' ) );
$ids['login'] = um_get_core_page( 'login' );
echo wp_json_encode( $ids );
''' % tuple(json.dumps(v) for v in (TOKEN, PASSWORD, TITLE)))


def leaks(html):
    return TITLE in html or 'Short summary ' + TOKEN in html


try:
    anonymous = browser(follow=False)
    status, _, location, _ = request(anonymous, fixture['event_url'])
    check(status == 302 and location.startswith(fixture['login']) and urllib.parse.quote(fixture['event_url'], safe='') in location,
          'a guest opening an event is sent to log in, with the event to return to')
    status, _, _, html = request(browser(), location)
    check(status == 200 and 'name="redirect_to"' in html and fixture['event_url'] in html, 'the login form carries the event to return to')

    paths = [fixture['draft_url'], '?post_type=event', '?post_type=event&s=' + TOKEN, '?s=' + TOKEN, '?feed=rss2&post_type=event',
             fixture['event_url'] + 'feed/', fixture['event_url'] + 'embed/', 'wp-json/wp/v2/event', 'wp-json/wp/v2/event/%d' % fixture['event'],
             'wp-json/wp/v2/event_type', 'wp-json/wp/v2/search?search=' + TOKEN,
             'wp-json/oembed/1.0/embed?url=' + urllib.parse.quote(fixture['event_url']), 'wp-sitemap.xml', 'wp-sitemap-posts-event-1.xml']
    for path in paths:
        url = path if path.startswith('http') else BASE + path
        status, _, location, html = request(anonymous, url)
        check(not leaks(html) and status in (404, 200 if '?s=' in path or 'search?' in path else 404) and not location,
              'guests get nothing from ' + path.replace(BASE, ''))

    company, landed, html = login('ee-vis-company-' + TOKEN, fixture['event_url'])
    check(landed == fixture['event_url'] and TITLE in html, 'after logging in, a company returns to the event it asked for')
    check('Short summary ' + TOKEN in html and '10 June 2031, 09:00 – 11 June 2031, 17:30' in html and 'Hybrid' in html
          and '1 June 2031, 23:59' in html and '80 companies' in html, 'the event page shows the short description, times, format, deadline and places')
    for url in [fixture['draft_url'], fixture['draft_url'] + '&preview=true']:
        status, _, _, html = request(company, url)
        check(status == 404 and TITLE + ' draft' not in html, 'a company cannot open a draft event, even as a preview')
    status, _, _, html = request(company, fixture['cancelled_url'])
    check(status == 200 and 'This event has been cancelled.' in html and 'ee-registration-cancelled' in html and 'b2b_register_event' not in html,
          'a company sees a cancelled event as cancelled')
    status, _, _, html = request(company, BASE + 'wp-json/wp/v2/event/%d' % fixture['event'])
    check(status == 404 and not leaks(html), 'companies cannot read events through the REST API either')

    subscriber, _, _ = login('ee-vis-subscriber-' + TOKEN)
    status, _, _, html = request(subscriber, fixture['event_url'])
    check(status == 404 and not leaks(html), 'a logged-in account without a company cannot open events')

    admin, _, _ = login('ee-vis-administrator-' + TOKEN)
    status, _, _, html = request(admin, fixture['draft_url'] + '&preview=true')
    check(status == 200 and TITLE + ' draft' in html, 'administrators can preview draft events')

    edit_url = BASE + 'wp-admin/post.php?post=%d&action=edit' % fixture['incomplete']
    status, _, _, html = request(admin, edit_url)
    check(status == 200 and 'Short description *' in html and 'Registration deadline' in html and 'b2b_event_details_nonce' in html,
          'the edit screen uses the classic editor with the event details box')
    form = Forms(html, 'post').fields
    form = [field for field in form if field[0] not in ('post_status', 'save', 'publish')]
    form += [['publish', 'Publish'], ['post_status', 'publish'], ['short_description', 'Will not be enough']]
    status, url, _, html = request(admin, BASE + 'wp-admin/post.php', form)
    state = php('echo wp_json_encode( array( get_post_status( %d ), get_post_meta( %d, "short_description", true ) ) );' % (fixture['incomplete'], fixture['incomplete']))
    check(state == ['draft', 'Will not be enough'] and 'message=10' in url, 'publishing an incomplete event keeps it a draft')
    check('The event was saved as a draft, not published.' in html and 'Enter the start date and time.' in html and 'Choose an event type.' in html,
          'the edit screen lists what to fix before publishing')

    registration = php('$id = wp_insert_post( array( "post_type" => "event_registration", "post_status" => "publish", "post_title" => "Visibility fixture" ) );'
                       'update_post_meta( $id, "event_id", %d ); echo $id;' % fixture['event'])
    status, _, _, html = request(admin, BASE + 'wp-admin/edit.php?post_type=event&s=' + urllib.parse.quote(TITLE))
    check('Event status' in html and 'Cancelled' in html, 'the event list shows each event\'s status')
    status, _, _, html = request(admin, BASE + 'wp-admin/post.php?post=%d&action=edit' % fixture['event'])
    check('This event has registrations, so it can be cancelled but not deleted.' in html and 'submitdelete' not in html,
          'an event with registrations offers no delete or trash link')
    php('wp_delete_post( %d, true ); echo "null";' % registration)
finally:
    php('''
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $ids = json_decode( %s, true );
    foreach ( array( 'event', 'draft', 'cancelled', 'incomplete' ) as $key ) { wp_delete_post( $ids[ $key ], true ); }
    foreach ( array( 'company', 'subscriber', 'admin' ) as $key ) { wp_delete_user( $ids[ $key ] ); }
    echo 'null';
    ''' % json.dumps(json.dumps(fixture)))
