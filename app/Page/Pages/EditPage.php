<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Model\Site\SiteRepository;
use Vici\Model\Site\SiteTypeRepository;
use Vici\Model\Site\Edit\SiteFormData;
use Vici\Model\Site\Image\ImageUploader;
use Vici\Model\Site\Tag\TagRepository;
use Vici\Model\Site\Line\KmlImporter;
use Vici\Model\License\LicenseRepository;
use Vici\Identifiers\IdentifierTypeRepository;

class EditPage extends PageRenderer
{
    private Session $session;
    private string $template = 'edit.tpl';
    private array $errors = [];
    private ?string $message = null;

    public function __construct(Session $session, ?int $siteId = null)
    {
        $this->session = $session;
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $db = $session->getDBConnector();
        $siteRepo = new SiteRepository($db);
        $site = $siteId !== null ? $siteRepo->findById($siteId) : null;

        if ($siteId !== null && $site === null) {
            http_response_code(404);
            $this->assign('edit_fatal', $this->session->translator->get('Place not found.'));
            return;
        }

        $tab = $session->getRequestedVariant();
        if (!in_array($tab, ['image', 'lines'], true)) {
            $tab = 'data';
        }
        if ($site === null) {
            $tab = 'data';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePost($tab, $site, $siteRepo, $db);
            return;
        }

        if ($site === null && empty($_GET['kind'])) {
            $this->assignKindChooser($db);
            return;
        }

        $this->assignFormVars($site, $tab, $db);
    }

    private function handlePost(string $tab, $site, SiteRepository $siteRepo, $db): void
    {
        // post_max_size exceeded: PHP empties $_POST and $_FILES entirely
        if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $this->errors[] = 'The uploaded file is too large. Maximum allowed size is ' .
                ini_get('post_max_size') . 'B.';
            $this->assignFormVars($site, $tab, $db);
            return;
        }
        if (!$this->session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
            $this->errors[] = 'Invalid form token. Please reload the page and try again.';
            $this->assignFormVars($site, $tab, $db);
            return;
        }
        switch ($tab) {
            case 'image':
                $this->handleImagePost($site, $db);
                break;
            case 'lines':
                $this->handleLinesPost($site);
                break;
            default:
                $this->handleDataPost($site, $siteRepo);
                break;
        }
        $this->assignFormVars($site, $tab, $db);
    }

    private function handleDataPost($site, SiteRepository $siteRepo): void
    {
        $siteId = $site !== null ? $site->id : null;
        $post = $_POST;
        $post['edit_full'] = self::sanitizeRichHtml(trim((string)($post['edit_full'] ?? '')));
        $data = SiteFormData::fromPost(
            $post,
            $siteId,
            new IdentifierTypeRepository($this->session->getDBConnector())
        );

        if ($data->hasErrors()) {
            $this->errors = $data->getErrors();
            return;
        }

        // tags are never created here — only existing ones can be linked;
        // new tags are managed on the /tags page (trusted users)
        $tagRepo = new TagRepository($this->session->getDBConnector());
        $unknown = [];
        foreach (explode(',', (string)($_POST['frm_tags'] ?? '')) as $label) {
            $label = mb_substr(trim($label), 0, 63);
            if (mb_strlen($label) >= 2 && $tagRepo->findTagByLabel($label) === null) {
                $unknown[] = $label;
            }
        }
        if ($unknown !== []) {
            // the pointer to the Tags page is only actionable for trusted users
            $key = $this->session->getUser()->isTrusted()
                ? 'These tags do not exist: %s — remove them or choose existing tags. You can create new tags via the “Tags” menu.'
                : 'These tags do not exist: %s — remove them or choose existing tags.';
            $this->errors[] = sprintf(
                $this->session->translator->get($key),
                implode(', ', $unknown)
            );
            return;
        }

        $userId = $this->session->getUser()->getId();
        try {
            $newId = $siteRepo->save($data, $userId, $this->session->getLanguage());
        } catch (\RuntimeException $e) {
            // e.g. an identifier type deleted while the form was open —
            // the save rolled back, the user's input is re-shown for retry
            $this->errors[] = $e->getMessage();
            return;
        }
        $this->processTags($newId, $userId);
        header('Location: /vici/' . $newId);
        exit;
    }

    /**
     * Link/unlink tags posted with the site form. Only existing tags are
     * linked — unknown labels are rejected before the save.
     */
    private function processTags(int $siteId, int $userId): void
    {
        $tagRepo = new TagRepository($this->session->getDBConnector());
        $changed = false;

        foreach ((array)($_POST['remove_tags'] ?? []) as $tagId) {
            $tagRepo->unlink((int)$tagId, $siteId);
            $changed = true;
        }

        foreach (explode(',', (string)($_POST['frm_tags'] ?? '')) as $label) {
            $label = mb_substr(trim($label), 0, 63);
            if (mb_strlen($label) < 2) {
                continue;
            }
            $tagId = $tagRepo->findTagByLabel($label);
            if ($tagId !== null) {
                $tagRepo->link($tagId, $siteId, $userId);
                $changed = true;
            }
        }

        if ($changed) {
            $siteRepo = new SiteRepository($this->session->getDBConnector());
            $siteRepo->touchEditStamp($siteId, $userId);
        }
    }

    // the posted license must be selectable by this user: uploadable
    // licenses for everyone; non-uploadable ones (e.g. "all rights
    // reserved") only for trusted users and admins
    private function isLicenseAllowed(int $licenseId): bool
    {
        $license = (new LicenseRepository($this->session->getDBConnector()))->findById($licenseId);
        if ($license === null) {
            return false;
        }
        return $license->isUserSelectable || $this->session->getUser()->isTrusted();
    }

    private function handleImagePost($site, $db): void
    {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $code = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
            $this->errors[] = match ($code) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
                    'The image file is too large. Maximum allowed size is ' . ini_get('upload_max_filesize') . 'B.',
                default => 'Please choose an image file to upload.',
            };
            return;
        }

        $title = trim($_POST['frm_title'] ?? '');
        if (strlen($title) < 3) {
            $this->errors[] = 'The title is too short.';
        }

        $ownWork = ($_POST['frm_ownership'] ?? '1') === '1';
        if ($ownWork && !isset($_POST['frm_agree'])) {
            $this->errors[] = 'You need to agree with the license.';
        }
        if (!$ownWork && !isset($_POST['frm_licensed'])) {
            $this->errors[] = 'No license selected.';
        }

        $licenseId = (int)($_POST['frm_license'] ?? ImageUploader::DEFAULT_LICENSE);
        if (!$this->isLicenseAllowed($licenseId)) {
            $this->errors[] = 'No license selected.';
        }

        $filename = $_FILES['file']['name'];
        if (preg_match('/\.(jpe?g|gif|png)$/i', $filename) === 0) {
            $this->errors[] = 'Unsupported file type.';
        }

        if (count($this->errors) > 0) {
            return;
        }

        $uploader = new ImageUploader();
        $ok = $uploader->store(
            $_FILES['file']['tmp_name'],
            $filename,
            $this->session->getUser()->getId(),
            $site->id,
            $title,
            trim($_POST['frm_text'] ?? ''),
            $this->session->getLanguage(),
            $ownWork,
            trim($_POST['frm_owner'] ?? ''),
            $licenseId,
            trim($_POST['frm_attribute'] ?? ''),
            trim($_POST['frm_source'] ?? '')
        );

        if ($ok) {
            $siteRepo = new SiteRepository($this->session->getDBConnector());
            $siteRepo->touchEditStamp($site->id, $this->session->getUser()->getId());
            $this->message = 'Image uploaded successfully.';
        } elseif ($uploader->getDuplicateImageId() !== null) {
            $this->errors[] = sprintf(
                $this->session->translator->get($uploader->getErrorMessage()),
                $uploader->getDuplicateImageId()
            );
        } else {
            $this->errors[] = $uploader->getErrorMessage();
        }
    }

    private function handleLinesPost($site): void
    {
        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $code = $_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE;
            $this->errors[] = match ($code) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
                    'The KML or KMZ file is too large. Maximum allowed size is ' . ini_get('upload_max_filesize') . 'B.',
                default => 'Please choose a KML or KMZ file to upload.',
            };
            return;
        }
        if (preg_match('/\.(kml|kmz)$/i', $_FILES['file']['name']) === 0) {
            $this->errors[] = 'Unsupported file type, please upload a KML or KMZ file.';
            return;
        }

        $lineKind = (int)($_POST['frm_linekind'] ?? 5);
        if ($lineKind < 1 || $lineKind > 5) {
            $lineKind = 5;
        }

        $licenseId = (int)($_POST['frm_license'] ?? ImageUploader::DEFAULT_LICENSE);
        if (!$this->isLicenseAllowed($licenseId)) {
            $this->errors[] = 'No license selected.';
            return;
        }

        $importer = new KmlImporter();
        $ok = $importer->replaceLinesForSite(
            $_FILES['file']['tmp_name'],
            $site->id,
            $this->session->getUser()->getId(),
            $lineKind,
            $licenseId,
            trim($_POST['frm_owner'] ?? ''),
            trim($_POST['frm_attribute'] ?? '')
        );

        if ($ok) {
            $siteRepo = new SiteRepository($this->session->getDBConnector());
            $siteRepo->touchEditStamp($site->id, $this->session->getUser()->getId());
            $this->message = 'Lines were processed successfully. Any previous lines for this place were replaced.';
        } else {
            $this->errors[] = $importer->getErrorMessage();
        }
    }

    private function assignFormVars($site, string $tab, $db): void
    {
        $typeRepo = new SiteTypeRepository($db);
        $siteTypes = [];
        $typeTitles = [];
        foreach ($typeRepo->getAll() as $type) {
            $title = $this->session->translator->get($type->title);
            $siteTypes[] = ['id' => $type->id, 'title' => $title];
            $typeTitles[$type->id] = $title;
        }

        $licenseRepo = new LicenseRepository($db);
        // trusted users and admins may select any license, including
        // non-uploadable ones like "all rights reserved"
        $isTrusted = $this->session->getUser()->isTrusted();
        $licenses = [];
        foreach ($licenseRepo->findAll() as $license) {
            if ($license->isUserSelectable || $isTrusted) {
                $licenses[] = ['id' => $license->id, 'title' => $license->name];
            }
        }

        $isNew = $site === null;
        $lang = $this->session->getLanguage();
        $locale = (!$isNew) ? $site->locales->getByLanguage($lang) : null;

        $posted = $_SERVER['REQUEST_METHOD'] === 'POST';

        // identifier rows for the /edit list: type key + canonical value,
        // plus the inputable types for the add-row dropdown (IDENTIFIERS.md)
        $typeRepo = new IdentifierTypeRepository($db);
        $extIds = [];
        if ($posted) {
            $keys = is_array($_POST['extid_type'] ?? null) ? $_POST['extid_type'] : [];
            $values = is_array($_POST['extid_value'] ?? null) ? $_POST['extid_value'] : [];
            foreach ($keys as $i => $key) {
                $key = (string)$key;
                $id = (string)($values[$i] ?? '');
                $type = $typeRepo->byKey($key);
                $extIds[] = ['key' => $key, 'id' => $id,
                             'display' => $type !== null ? $type->notation($id) : $key . ':' . $id];
            }
        } elseif (!$isNew) {
            foreach ($site->identifiers as $identifier) {
                if ($identifier !== null && $identifier->type !== null) {
                    $extIds[] = ['key' => $identifier->type->key, 'id' => $identifier->value,
                                 'url' => $identifier->uri, 'display' => $identifier->getQname()];
                }
            }
        }
        $extidTypes = array_map(fn($t) => [
            'key' => $t->key,
            'label' => $t->label,
            'example' => $t->example,
            'pattern' => $t->htmlPattern(),
        ], $typeRepo->inputable());

        $this->assign('edit_tab', $tab);
        $this->assign('is_new', $isNew);
        $this->assign('pntid', $isNew ? '' : $site->id);
        $this->assign('site_name', !$isNew ? $site->defaultTitle : '');
        $this->assign('siteTypes', $siteTypes);
        $this->assign('licenses', $licenses);
        $this->assign('default_license', ImageUploader::DEFAULT_LICENSE);

        $this->assign('f_title', $posted ? ($_POST['kop_edit'] ?? '') : ($locale->title ?? (!$isNew ? $site->defaultTitle : '')));
        $this->assign('f_summary', $posted ? ($_POST['short_edit'] ?? '') : ($locale->summary ?? (!$isNew ? $site->defaultSummary : '')));
        $this->assign('f_annotation', $posted ? ($_POST['edit_full'] ?? '') : ($locale->description ?? ''));
        $this->assign('f_kind', $posted ? (int)($_POST['kindselect'] ?? 0) : (!$isNew ? $site->type->id : (int)($_GET['kind'] ?? 0)));
        $this->assign('edit_lang_notice', sprintf(
            $this->session->translator->get('You are editing only the %s version of the title, summary and description.'),
            strtoupper($lang)
        ));
        $this->assign('f_coords', $posted ? ($_POST['coords_frm'] ?? '') : (!$isNew ? $site->representativeLocation->latitude . ', ' . $site->representativeLocation->longitude : ''));
        $this->assign('f_visible', $posted ? (int)($_POST['visibilityselect'] ?? 1) : (!$isNew ? (int)$site->isVisible : 1));
        $this->assign('f_accuracy', $posted ? ($_POST['accuracyselect'] ?? '') : (!$isNew ? $site->representativeLocation->qualifier : ''));
        $this->assign('accuracy_options', array_map(
            fn($i) => $this->session->translator->get("accuracy_$i"),
            range(0, 5)
        ));
        $this->assign('f_start', $posted ? ($_POST['start_yr'] ?? '') : (!$isNew ? ($site->period->startQualifier ?: $site->period->startYear) : ''));
        $this->assign('f_end', $posted ? ($_POST['end_yr'] ?? '') : (!$isNew ? $this->endYearDisplay($site) : ''));
        $this->assign('ext_ids', $extIds);
        $this->assign('extid_types', $extidTypes);

        $tagRepo = new TagRepository($db);
        $this->assign('site_tags', !$isNew ? $tagRepo->getForSite($site->id, $this->session->getLanguageChain()) : []);
        $this->assign('f_tags', $posted ? ($_POST['frm_tags'] ?? '') : '');

        $this->assign('form_errors', array_map(
            fn($e) => $this->session->translator->get($e),
            $this->errors
        ));
        $this->assign('form_message', $this->message !== null
            ? $this->session->translator->get($this->message) : null);
    }

    /**
     * Kind chooser for new sites: grouped cards with marker icon, example
     * image and explanation, linking to /add?kind=N. Mirrors the legacy
     * new.php selection page.
     */
    private function assignKindChooser($db): void
    {
        $typeRepo = new SiteTypeRepository($db);
        $typeTitles = [];
        foreach ($typeRepo->getAll() as $type) {
            $typeTitles[$type->id] = $this->session->translator->get($type->title);
        }

        $groups = [
            ['title' => $this->session->translator->get('Settlements'), 'items' => [
                [3, 'uploads/cut.jpg'], [9, 'uploads/vicus_micia_031.jpg'], [14, 'uploads/wijster.png'],
            ]],
            ['title' => $this->session->translator->get('Military buildings'), 'items' => [
                [4, 'uploads/portchester_castle_02.jpg'], [15, 'uploads/2012_20_0126.jpg'], [25, 'uploads/dsc_6439.jpg'],
            ]],
            ['title' => $this->session->translator->get('Infrastructural'), 'items' => [
                [1, 'uploads/Aqueduct_de_les_Ferreres.jpg'], [23, 'uploads/22671093.jpg'], [22, 'uploads/Alcantara_Bridge.jpg'],
            ]],
            ['title' => $this->session->translator->get('Roman buildings'), 'items' => [
                [13, 'uploads/9290725317_90c5c45a56_h.jpg'], [7, 'uploads/Herberg_Nijmegen.jpg'],
                [12, 'uploads/Merida_Roman_Theatre.jpg'], [2, 'uploads/baths_of_diocletian_antmoose1.jpg'],
                [11, 'uploads/Baalbek_Temple_of_Bacchus.jpg'], [6, 'uploads/2011_16_0008.jpg'],
                [5, 'uploads/img_2163_fotor.jpg'], [21, 'uploads/Trier_Porta-Negra.jpg'],
            ]],
            ['title' => $this->session->translator->get('Smaller objects'), 'items' => [
                [16, 'uploads/aphrodisias_sebasteion02.jpg'], [20, 'uploads/roemischer_meilenstein_juelich_2009.jpg'],
                [10, 'uploads/de_meern1_2.png'], [17, 'uploads/40d_4215.jpg'], [18, 'uploads/dsc_6634.jpg'],
            ]],
            ['title' => $this->session->translator->get('Current day objects or locations'), 'items' => [
                [24, 'uploads/cesar_sa_mort.png'], [8, 'uploads/museum_het_valkhof_nijmegen_netherlands_9566990543_.jpg'],
                [19, 'uploads/Nieuw_Wulven2.jpg'],
            ]],
        ];

        $chooserGroups = [];
        foreach ($groups as $group) {
            $items = [];
            foreach ($group['items'] as [$kindId, $image]) {
                $items[] = [
                    'id' => $kindId,
                    'title' => $typeTitles[$kindId] ?? '',
                    'image' => $image,
                    'desc' => $this->session->translator->get('markerdef.' . $kindId),
                ];
            }
            $chooserGroups[] = ['title' => $group['title'], 'items' => $items];
        }

        $this->assign('show_kind_chooser', true);
        $this->assign('kind_groups', $chooserGroups);
        $this->assign('is_new', true);
        $this->assign('edit_tab', 'data');
        $this->assign('form_errors', []);
        $this->assign('form_message', null);
    }

    private function endYearDisplay($site): string
    {
        // the stored qualifier is authoritative: '' stays empty (handled
        // like 'unknown' semantically), 'open'/'unknown' are shown as typed
        if ($site->period->endQualifier !== null && $site->period->endQualifier !== '') {
            return $site->period->endQualifier;
        }
        $endYear = $site->period->endYear;
        return match (true) {
            $endYear === null || $endYear == 0 => '',
            $endYear == 9999 => 'open',
            default => (string)$endYear,
        };
    }
}
