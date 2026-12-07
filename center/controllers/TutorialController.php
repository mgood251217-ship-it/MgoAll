<?php
require_once __DIR__ . '/../functions/centerApi.php';
class TutorialController {
    public function __construct($db = null) {}
    public function all() { return CenterApi::get('/tutorials'); }
    public function find($id) { return CenterApi::get('/tutorials/' . (int)$id); }
    public function create($values, $video, $thumbnail) { return $this->save('/tutorials', $values, $video, $thumbnail); }
    public function update($id, $values, $video, $thumbnail) { return $this->save('/tutorials/' . (int)$id . '/update', $values, $video, $thumbnail); }
    public function delete($id) { return CenterApi::post('/tutorials/' . (int)$id . '/delete'); }
    private function save($path, $values, $video, $thumbnail) {
        return CenterApi::request('POST', $path, $values, true, array_filter(['video' => $video, 'thumbnail' => $thumbnail]));
    }
}
