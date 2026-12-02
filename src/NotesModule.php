<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Auth\Permission;
use SchoolOs\ModuleApi\Auth\PermissionBundle;
use SchoolOs\ModuleApi\Auth\PermissionRegistrar;
use SchoolOs\ModuleApi\Auth\PositionType;
use SchoolOs\ModuleApi\Auth\Role;
use SchoolOs\ModuleApi\Http\Route;
use SchoolOs\ModuleApi\Integration\IntegrationAdapter;
use SchoolOs\ModuleApi\Integration\IntegrationFunction;
use SchoolOs\ModuleApi\Job\Job;
use SchoolOs\ModuleApi\Manifest;
use SchoolOs\ModuleApi\Menu\MainModule;
use SchoolOs\ModuleApi\Menu\Screen;
use SchoolOs\ModuleApi\Module;
use SchoolOs\ModuleApi\Notification\Notification;
use SchoolOs\ModuleApi\Portal\ParentPortalModule;
use SchoolOs\ModuleApi\Portal\StudentPortalModule;
use SchoolOs\ModuleApi\Registrar;
use SchoolOs\ModuleApi\Settings\Setting;
// template:adapter-begin
use SchoolOs\ModuleApi\Website\WebsiteFeedSource;
use SchoolOsExample\Notes\Adapter\WebsitePosters;
// template:adapter-end

/**
 * The example module of the template: a main module with a screen listing notes (with an „Új jegyzet” form for those
 * holding its write right) and a screen of the note keepers' role (the parents' acknowledgements), a tile and a page on
 * the student portal, a tile and a page on the parent portal where a parent acknowledges a note meant for parents (the
 * keepers get a staff notification), a setting and a data lifecycle job deleting the notes older than it.
 *
 * Its integration function, example_notes.note_feed, takes notes from an outside system: pushed over HTTPS by a
 * middleware ({@see NoteFeedInbox}; bin/push-notes.php is such a sender) or pulled by a job through the in-process
 * adapter the installation bound ({@see NoteFeedPull}; two adapters: {@see SampleNoteFeed} on synthetic data,
 * {@see HttpNoteFeed} over the host's outbound HTTPS).
 * template:adapter-begin
 * It also brings an in-process adapter of an existing core function, core.website_feed ({@see WebsitePosters}).
 * template:adapter-end
 *
 * Its rights: it proposes two permission bundles (a reader's and a keeper's, the latter with its sensitive action right)
 * and a functional position type; the installation's rights admin approves them, the module never grants. A keeper is
 * listed in its own table or holds the action right {@see MODERATE} ({@see NoteKeeper}). Built only on the module API;
 * its tables come from its own migrations (database/migrations/).
 */
final class NotesModule implements Module
{
    public const NAME = 'example_notes';
    public const MAIN_MODULE = 'Példamodul';
    public const SCREEN = 'example_notes';
    public const ACKS_SCREEN = 'example_notes_acks';
    public const KEEPER = 'example_notes_keeper';
    /** Its action right: acknowledges for the institution what the parents saw (sensitive: never passed to a substitute). */
    public const MODERATE = 'example_notes_moderate';
    public const PORTAL_KEY = 'peldamodul';
    public const ACK_EVENT = 'parent_ack';
    public const TABLES = ['example_notes', 'example_notes_keepers', 'example_notes_acks'];
    // template:adapter-begin
    /** The provider of its core.website_feed adapter ({@see WebsitePosters}). */
    public const POSTERS = self::NAME.'.posters';
    // template:adapter-end

    public function manifest(): Manifest
    {
        return new Manifest(self::NAME, tables: self::TABLES);
    }

    public function register(Registrar $registrar): void
    {
        $registrar->mainModule(new MainModule(self::MAIN_MODULE, 'bi-journal-text', [
            new Screen('Jegyzetek', self::SCREEN, 'example_notes-note'),
            // a screen of a role: in the menu of those the rule holds for, the handler checks it too
            new Screen('Visszaigazolások', self::ACKS_SCREEN, 'bi-check2-circle', self::KEEPER),
        ], [self::MODERATE => 'Jegyzetfelelős (visszaigazolások)']));
        // its rights' offers: bundles of its own rights, versioned; the admin approves them as roles. An optional
        // extension of the registrar: an older host's registrar has none, and the module works without them
        if ($registrar instanceof PermissionRegistrar) {
            $registrar->permission(new Permission(self::MODERATE, sensitive: true));
            $registrar->positionType(new PositionType('example_notes.coordinator', 'Jegyzetkoordinátor', maxHolders: 2));
            $registrar->permissionBundle(new PermissionBundle('example_notes.reader', 1, 'Jegyzetek olvasója', [self::SCREEN.'_o'],
                'Látja a jegyzeteket.'));
            $registrar->permissionBundle(new PermissionBundle('example_notes.keeper', 2, 'Jegyzetfelelős', [self::SCREEN.'_o', self::SCREEN.'_i', self::MODERATE],
                'Kezeli a jegyzeteket, és látja a szülők visszaigazolásait.', ['example_notes.coordinator', 'school.secretary']));
        }
        $registrar->role(new Role(self::KEEPER, NoteKeeper::class));
        $registrar->route(Route::get('/example_notes', NotesPage::class)->screen(self::SCREEN));
        // a write: the screen's read right and its write right (`_i`), both checked by the host before the handler
        $registrar->route(Route::post('/example_notes', NoteCreate::class)->screen(self::SCREEN)->requires(self::SCREEN.'_i'));
        $registrar->route(Route::get('/'.self::ACKS_SCREEN, AcknowledgementsPage::class));
        $registrar->studentPortalModule(new StudentPortalModule(self::PORTAL_KEY, self::MAIN_MODULE, NotesPortal::class));
        $registrar->parentPortalModule(new ParentPortalModule(self::PORTAL_KEY, self::MAIN_MODULE, NotesParentPortal::class));
        $registrar->portalStylesheet('portal.css');
        $registrar->notification(new Notification(self::NAME, self::ACK_EVENT, 'Példamodul – szülői visszaigazolás',
            'Ha egy szülő tudomásul vesz egy szülőknek szóló jegyzetet.', role: self::KEEPER, link: '/'.self::ACKS_SCREEN));
        // its keys in its block of the configuration (modules.example_notes), checked at startup
        $registrar->setting('retention_days', Setting::integer(1, 3660)->default(365)->describe('days a note is kept'));
        $registrar->job(new Job('example-notes-retention', '15 3 * * *',
            'Példamodul: a megőrzési időnél régebbi jegyzetek törlése (kikapcsolt modulnál is).', NotesRetention::class, dataLifecycle: true));
        // the integration contract: the module's function, and two in-process adapters of it; which one serves
        // (if any) is the installation's choice (adapters.example_notes.note_feed.<instance>)
        $registrar->integrationFunction(new IntegrationFunction(NoteFeed::FUNCTION, NoteFeed::VERSION, NoteFeed::class,
            [NoteFeed::FOR_PARENTS], NoteFeedInbox::class, 'Jegyzetek egy külső rendszerből'));
        $registrar->integrationAdapter(new IntegrationAdapter('example_notes.sample_feed', NoteFeed::FUNCTION, '1.0', SampleNoteFeed::class, [NoteFeed::FOR_PARENTS]));
        $registrar->integrationAdapter(new IntegrationAdapter('example_notes.http_feed', NoteFeed::FUNCTION, '1.0', HttpNoteFeed::class, [NoteFeed::FOR_PARENTS]));
        $registrar->setting('feed_url', Setting::string()->default('')->describe('the outside JSON feed of the provider example_notes.http_feed'));
        $registrar->job(new Job('example-notes-feed', '*/15 * * * *',
            'Példamodul: jegyzetek a külső forrásból (ha a telepítés adaptert kötött hozzá).', NoteFeedPull::class));
        // template:adapter-begin
        // an adapter of an existing core function: the host's poster sync calls it once the installation binds it
        // (adapters.core.website_feed.<instance>); the host builds it per call, for the instance it serves
        $registrar->integrationAdapter(new IntegrationAdapter(self::POSTERS, WebsiteFeedSource::FUNCTION, WebsiteFeedSource::VERSION, WebsitePosters::class));
        $registrar->setting('posters_url', Setting::string()->pattern('~^(|https://[^\s/?#@]+/[^\s#]*)$~')->default('')
            ->example('https://www.example.org/posters/{instance}.json')
            ->describe('the website\'s poster list for core.website_feed; {instance} is the bound instance; the binding\'s endpoints allow it and the images'));
        // template:adapter-end
    }
}
