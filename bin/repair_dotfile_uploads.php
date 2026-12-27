<?php
/**
 * Repair uploads whose filename starts with a dot (/uploads/.jpg,
 * /uploads/._024.jpg). Old upload code stripped non-Latin characters and
 * could leave such names. The imageserver refuses them and
 * sync-images-to-s3.php skipped them, so these images are broken.
 *
 * - An image whose original is in <uploads-dir>, with the checksum known in
 *   the database, is stored as {id}_{rest of the name} and its path updated.
 *   The original file is left alone.
 * - The others are only listed, or hidden with --hide-missing. A place whose
 *   default photo gets hidden receives its first working photo as default.
 *
 * Usage: php bin/repair_dotfile_uploads.php [--apply] [--hide-missing] <uploads-dir>
 *
 * Without --apply nothing is changed. Can be run again safely.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Vici\DB\DBConnector;
use Vici\Storage\LocalImageStorage;
use Vici\Storage\S3ImageStorage;

Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$apply = in_array('--apply', $argv, true);
$hideMissing = in_array('--hide-missing', $argv, true);
$dirs = array_values(array_filter(array_slice($argv, 1), fn($arg) => !str_starts_with($arg, '--')));
if (count($dirs) !== 1 || !is_dir($dirs[0])) {
    fwrite(STDERR, "Usage: php bin/repair_dotfile_uploads.php [--apply] [--hide-missing] <uploads-dir>\n");
    exit(1);
}

$db = new DBConnector();
$storage = !empty($_ENV['S3_BUCKET']) ? new S3ImageStorage() : new LocalImageStorage();
echo 'Storage: ' . $storage::class . ($apply ? '' : ' (dry run, nothing is changed)') . "\n";

$images = $db->query(
    "SELECT img_id, img_path, img_hide, imgd_md5sum FROM images JOIN img_data ON imgd_imgid = img_id
     WHERE img_path LIKE '/uploads/.%' ORDER BY img_id"
)->fetchAll(PDO::FETCH_ASSOC);

$repaired = $failed = 0;
$missing = [];
$rename = $db->prepare('UPDATE images SET img_path = ? WHERE img_id = ? AND img_path = ?');
foreach ($images as $image) {
    $id = (int)$image['img_id'];
    $old = basename($image['img_path']);
    $file = $dirs[0] . '/' . $old;
    if (!is_file($file) || md5_file($file) !== $image['imgd_md5sum']) {
        $missing[$id] = $image;
        echo "missing  $id {$image['img_path']}" . (is_file($file) ? ' (the file is another image)' : '') . "\n";
        continue;
    }
    $info = pathinfo($old);
    $rest = trim($info['filename'], '._');
    $new = $id . ($rest !== '' ? '_' . $rest : '') . '.' . $info['extension'];
    if ($apply) {
        // put() moves its source, so hand it a copy
        $copy = tempnam(sys_get_temp_dir(), 'vici');
        if ($storage->exists($new) || !copy($file, $copy) || !$storage->put($new, $copy)) {
            fwrite(STDERR, "FAILED   $id: could not store $new, or it exists already\n");
            @unlink($copy);
            $failed++;
            continue;
        }
        $rename->execute(["/uploads/$new", $id, $image['img_path']]);
    }
    $repaired++;
    echo "repaired $id {$image['img_path']} -> /uploads/$new\n";
}

$hidden = 0;
$toHide = array_keys(array_filter($missing, fn($image) => !$image['img_hide']));
if ($hideMissing && $toHide) {
    $list = implode(',', $toHide);
    $db->beginTransaction();
    try {
        $places = $db->query(
            "SELECT l.pil_pnt, l.pil_img,
                    (SELECT MIN(o.pil_img) FROM pnt_img_lnk o JOIN images ON img_id = o.pil_img
                     WHERE o.pil_pnt = l.pil_pnt AND img_hide = 0 AND img_path <> '' AND img_path NOT LIKE '/uploads/.%') AS next
             FROM pnt_img_lnk l WHERE l.pil_dflt = 1 AND l.pil_img IN ($list)"
        )->fetchAll(PDO::FETCH_ASSOC);
        $setDefault = $db->prepare('UPDATE pnt_img_lnk SET pil_dflt = (pil_img = ?) WHERE pil_pnt = ?');
        foreach ($places as $place) {
            if ($place['next'] === null) {
                echo "place {$place['pil_pnt']}: no other photo\n";
                continue;
            }
            $setDefault->execute([$place['next'], $place['pil_pnt']]);
            echo "place {$place['pil_pnt']}: default photo {$place['pil_img']} -> {$place['next']}\n";
        }
        $db->query("UPDATE images SET img_hide = 1 WHERE img_id IN ($list)");
        $apply ? $db->commit() : $db->rollBack();
        $hidden = count($toHide);
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

echo ($apply ? '' : '[dry run] ') . "$repaired repaired, " . count($missing) . " missing, $hidden hidden, $failed failed\n";
exit($failed > 0 ? 1 : 0);
