<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Vici\Session\Session;
use Vici\Page\Pages;
use Vici\API;
use Vici\Page\Api as ApiPage;
use Vici\Model\User\User;
use Vici\Security\AccessControl;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$session = new Session();

$accessControl = new AccessControl($session->getIP(), $session->getRequestedAction(), $session->hasUser(), $session->getDBConnector());

$action = null; // Initialize to prevent undefined variable error

switch ($session->getRequestedAction()) {
    case '':
        $action = fn() => (new Pages\HomePage($session))->display();
        break;
    case 'data-access':
        $accessControl->setIsBotTrapLink(true);
        $action = fn() => null;
        break;
    case 'sitemap.xml':
        $accessControl->setIsSitemapRequest(true);
        $action = fn() => (new Pages\SitemapPage($session))->display();
        break;
    case 'sitemap-tags.xml':
        $accessControl->setIsSitemapRequest(true);
        $action = fn() => (new Pages\SitemapTagsPage($session))->display();
        break;
    case 'favicon.ico':
        $action = function () {
            $path = __DIR__ . '/assets/favicon.ico';
            header('Content-Type: image/x-icon');
            header('Content-Length: ' . filesize($path));
            readfile($path);
        };
        break;
    case 'vici':
        switch ($session->getRequestedVariant()) {
            case 'kml':
                $accessControl->setRequiresAuthOrToken(true);
                $action = fn() => (new API\KML($session))->get();
                break;
            case 'rdf':
                $accessControl->setRequiresAuthOrToken(true);
                $action = fn() => (new API\RDF($session))->get();
                break;
            case 'default':
            case '':
                $accessControl->setIsRateLimitedAnonymously(true);
                $accessControl->setIsContentPage(true);
                $action = fn() => (new Pages\ItemPage($session))->display();
                break;
            default:
                http_response_code(404);
                $action = fn() => null;
                break;
        }
        break;
    case 'api':
        switch ($session->getRequestedItemRaw()) {
            case 'image-tags':
                $accessControl->setRequiresAuthenticatedUser(true);
                $action = fn() => (new ApiPage\TagApiController($session))->imageTags();
                break;
            case 'bulk-image-tags':
                $accessControl->setRequiresAuthenticatedUser(true);
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $action = fn() => (new ApiPage\TagApiController($session))->bulkImageTags();
                } else {
                    http_response_code(405);
                    $action = fn() => null;
                }
                break;
            case 'image-description':
                $accessControl->setRequiresAuthenticatedUser(true);
                $action = fn() => (new ApiPage\ImagePlacesController($session))->describe();
                break;
            case 'image-places':
                $accessControl->setRequiresAuthenticatedUser(true);
                $action = fn() => (new ApiPage\ImagePlacesController($session))->handle();
                break;
            case 'users':
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    // $accessControl->setIsBotAttractingLink(true);
                    // $accessControl->setIsRateLimitedAnonymously(true);
                    $action = fn() => (new ApiPage\UserApiController($session))->postCreateUser();
                } else {
                    http_response_code(405);
                    $action = fn() => null;
                }
                break;
            case 'extid':
                $accessControl->setRequiresAuthenticatedUser(true);
                $accessControl->setIsRateLimitedAnonymously(true);
                if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                    $action = fn() => (new ApiPage\ExtIdController())->check();
                } else {
                    http_response_code(405);
                    $action = fn() => null;
                }
                break;
            case 'tags':
                $accessControl->setRequiresAuthenticatedUser(true);
                if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                    $action = fn() => (new ApiPage\TagApiController($session))->suggest();
                } else {
                    http_response_code(405);
                    $action = fn() => null;
                }
                break;
            default:
                http_response_code(404);
                $action = fn() => null;
                break;
        }
        break;
    case 'images':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\ImageLibraryPage($session))->display();
        break;
    case 'image':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\ImagePage($session))->display();
        break;
    case 'tag':
        $accessControl->setIsRateLimitedAnonymously(true);
        $accessControl->setIsContentPage(true);
        $action = fn() => (new Pages\TagThemePage($session))->display();
        break;
    case 'identifier':
        $accessControl->setIsRateLimitedAnonymously(true);
        $accessControl->setIsContentPage(true);
        $action = fn() => (new Pages\IdentifierPage($session))->display();
        break;
    case 'identifiers':
        // common typo for /identifier/{key}
        header('Location: /identifier/' . $session->getRequestedItemRaw(), true, 301);
        exit;
    case 'search':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\SearchPage($session))->display();
        break;
    case 'additions':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\RecentlyAddedPage($session))->display();
        break;
    case 'changes':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\RecentlyChangedPage($session))->display();
        break;
    case 'about':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\AboutPage($session))->display();
        break;
    case 'privacy':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\PrivacyPage($session))->display();
        break;
    case 'contact':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\ContactPage($session))->display();
        break;
    case 'geojson.php':
        $accessControl->setRequiresToken(true);
        $accessControl->setIsGeoJsonRequest(true);
        $action = fn() => (new API\GeoJSON($session))->get();
        break;
    case 'highlight.php':
        $accessControl->setRequiresToken(true);
        $action = fn() => (new API\Highlights($session))->get();
        break;
    case 'images.php':
        $accessControl->setRequiresToken(true);
        $action = fn() => (new API\Images($session))->get();
        break;
    case 'captcha':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new ApiPage\CaptchaController())->getChallenge();
        break;
    case 'login':
        // $accessControl->setIsBotAttractingLink(true);
        $action = fn() => (new Pages\LoginPage($session))->display();
        break;
    case 'confirm':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\ConfirmPage($session))->display();
        break;
    case 'lostpw':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\LostPwPage($session))->display();
        break;
    case 'reset':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\ResetPwPage($session))->display();
        break;
    case 'register':
        // $accessControl->setIsBotAttractingLink (true);
        $action = fn() => (new Pages\RegisterPage($session))->display();
        break;
    case 'settings':
        $return = isset($_GET['return']) && preg_match('#^/[^/]#', $_GET['return'])
            ? '?return=' . urlencode($_GET['return']) : '';
        header('Location: /profile' . $return, true, 302);
        exit;
    case 'profile':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\SettingsPage($session))->display();
        break;
    case 'user':
        $accessControl->setIsRateLimitedAnonymously(true);
        $action = fn() => (new Pages\UserPage($session))->display();
        break;
    case 'usermail':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\UserMailPage($session))->display();
        break;
    case 'statistics':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\StatisticsPage($session))->display();
        break;
    case 'accesscontrol':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\AccessControlPage($session))->display();
        break;
    case 'tags':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\TagsAdminPage($session))->display();
        break;
    case 'extids':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\ExtIdsAdminPage($session))->display();
        break;
    case 'add':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\EditPage($session))->display();
        break;
    case 'edit':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\EditPage($session, $session->getRequestedItem()))->display();
        break;
    case 'edittext':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\TextEditPage($session))->display();
        break;
    case 'editimage':
        $accessControl->setRequiresAuthenticatedUser(true);
        $action = fn() => (new Pages\ImageEditPage($session))->display();
        break;
    case 'logout':
        $session->clearUser();
        $action = fn() => (new Pages\HomePage($session))->display();
        break;
    default:
        http_response_code(404);
        $action = fn() => null;
        break;
}

$accessControl->enforceAndRun($action);
