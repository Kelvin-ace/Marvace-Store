<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class MediaLibrary {
    private const TYPES=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','image/avif'=>'avif'];
    public function __construct(private PDO $db) {}

    public function upload(array $file,string $alt='',string $title=''): int {
        if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name'])) throw new RuntimeException('Choose an image to upload.');
        $size=(int)($file['size']??0);
        if ($size<1 || $size>8*1024*1024) throw new RuntimeException('Images must be 8 MB or smaller.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::TYPES[$mime])) throw new RuntimeException('Upload a JPG, PNG, WebP, GIF, or AVIF image.');
        $dimensions=@getimagesize($file['tmp_name']);
        if (!$dimensions || ($dimensions['mime']??'')!==$mime || $dimensions[0]<1 || $dimensions[1]<1 || $dimensions[0]>12000 || $dimensions[1]>12000) throw new RuntimeException('This image is invalid or too large.');
        $alt=mb_substr(trim($alt),0,500);$title=mb_substr(trim($title),0,500);
        $subdir=date('Y/m');$folder=dirname(__DIR__).'/public/media/uploads/'.$subdir;
        if (!is_dir($folder) && !mkdir($folder,0755,true) && !is_dir($folder)) throw new RuntimeException('Media storage is unavailable.');
        $filename=bin2hex(random_bytes(16)).'.'.self::TYPES[$mime];$target=$folder.'/'.$filename;
        if (!move_uploaded_file($file['tmp_name'],$target)) throw new RuntimeException('Could not store the uploaded image.');
        $path='/media/uploads/'.$subdir.'/'.$filename;
        try {
            $q=$this->db->prepare('INSERT INTO media (path,mime_type,alt_text,title,width,height) VALUES (?,?,?,?,?,?)');
            $q->execute([$path,$mime,$alt,$title?:$filename,$dimensions[0],$dimensions[1]]);
            return (int)$this->db->lastInsertId();
        } catch (\Throwable $e) {unlink($target);throw $e;}
    }

    public function update(int $id,string $alt,string $title): void {
        if ($id<1 || mb_strlen($alt)>500 || mb_strlen($title)>500) throw new RuntimeException('Invalid image metadata.');
        $q=$this->db->prepare('UPDATE media SET alt_text=?,title=? WHERE id=?');$q->execute([trim($alt),trim($title),$id]);
        if ($q->rowCount()===0) { $q=$this->db->prepare('SELECT id FROM media WHERE id=?');$q->execute([$id]);if (!$q->fetchColumn()) throw new RuntimeException('Image not found.'); }
    }

    public function replace(int $id,array $file,string $alt,string $title): void {
        $q=$this->db->prepare('SELECT id FROM media WHERE id=?');$q->execute([$id]);if (!$q->fetchColumn()) throw new RuntimeException('Image not found.');
        $newId=$this->upload($file,$alt,$title);
        $q=$this->db->prepare('SELECT path,mime_type,alt_text,title,width,height FROM media WHERE id=?');$q->execute([$newId]);$new=$q->fetch();
        $q=$this->db->prepare('UPDATE media SET path=?,mime_type=?,alt_text=?,title=?,width=?,height=? WHERE id=?');
        $q->execute([$new['path'],$new['mime_type'],$new['alt_text'],$new['title'],$new['width'],$new['height'],$id]);
        $this->db->prepare('DELETE FROM media WHERE id=?')->execute([$newId]);
        // Keep the former file: existing page HTML may refer to its URL directly.
    }

    public function delete(int $id): void {
        $q=$this->db->prepare('SELECT path,legacy_wp_id FROM media WHERE id=?');$q->execute([$id]);$media=$q->fetch();
        if (!$media) throw new RuntimeException('Image not found.');
        if ($media['legacy_wp_id']!==null || !preg_match('~^/media/uploads/[0-9]{4}/[0-9]{2}/[a-f0-9]{32}\.(?:jpe?g|png|webp|gif|avif)$~D',$media['path'])) throw new RuntimeException('Imported source media cannot be deleted here.');
        foreach ([
            'SELECT 1 FROM products WHERE thumbnail_media_id=? LIMIT 1',
            'SELECT 1 FROM product_variations WHERE image_media_id=? LIMIT 1',
            'SELECT 1 FROM product_gallery WHERE media_id=? LIMIT 1',
            'SELECT 1 FROM content WHERE featured_media_id=? LIMIT 1',
        ] as $sql) {$q=$this->db->prepare($sql);$q->execute([$id]);if ($q->fetchColumn()) throw new RuntimeException('This image is in use and cannot be deleted.');}
        $escapedPath=str_replace('/','\\/',$media['path']);
        $q=$this->db->prepare('SELECT 1 FROM content WHERE LOCATE(?,body_html)>0 OR LOCATE(?,structured_json)>0 OR LOCATE(?,structured_json)>0 LIMIT 1');$q->execute([$media['path'],$media['path'],$escapedPath]);
        if ($q->fetchColumn()) throw new RuntimeException('This image appears in page content.');
        $q=$this->db->prepare('SELECT 1 FROM settings WHERE LOCATE(?,value_json)>0 OR LOCATE(?,value_json)>0 LIMIT 1');$q->execute([$media['path'],$escapedPath]);
        if ($q->fetchColumn()) throw new RuntimeException('This image is used in website settings.');
        $file=dirname(__DIR__).'/public'.$media['path'];
        $this->db->prepare('DELETE FROM media WHERE id=?')->execute([$id]);
        if (is_file($file) && !unlink($file)) error_log('EDAPS orphan media file after deletion: '.basename($file));
    }
}
