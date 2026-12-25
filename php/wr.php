<?php
global $API_BASE;
global $is_mobile;
$MAX_SCORE = 9999999990;
$RECENT_LIMIT = isset($_COOKIE['recent_limit']) ? max(intval($_COOKIE['recent_limit']), 1) : 15;
$time_travel = (isset($_COOKIE['time_travel']) ? $_COOKIE['time_travel'] : false);
$time_travel = (!empty($_GET['time_travel']) ? $_GET['time_travel'] : $time_travel);
$layout = (isset($_GET['layout']) ? 'Old' : 'New');

$last_modified = curl_get($API_BASE . '/api/v1/replay/?ordering=-date&date__isnull=False&type=Score&limit=1' . ($time_travel ? '&date__lte=' . $time_travel : ''));
if (strpos($last_modified, 'Internal Server Error') !== false) {
    $_GET['error'] = 500;
    include_once('php/error.php');
    include_once('php/shared/postscript.php');
    die();
} else if (strpos($last_modified, 'Service Unavailable') !== false || strpos($last_modified, 'Not Found') !== false) {
    $_GET['error'] = 503;
    include_once('php/error.php');
    include_once('php/shared/postscript.php');
    die();
}

$last_modified = json_decode($last_modified, true);
if (count($last_modified['results']) === 0) {
    $last_modified = '';
} else {
    $last_modified = $last_modified['results'][0]['date'];
}
$wrs = [];
$player_wrs = (object) [];
$player_games = (object) [];
$overall = (object) [];
$diff_max = (object) [];
$full_names = (object) [];
$games_seen = [];
$diffs_seen = (object) [];
$shots_seen = (object) [];
$games = curl_get($API_BASE . '/api/v1/game/' . ($time_travel ? '?release_date__lte=' . $time_travel : ''));
$games = json_decode($games, true);
$wr_data = curl_get($API_BASE . '/api/v1/replay/?ordering=game,difficulty,shot&type=Score&region=Eastern&verified=true&historical=true' . ($time_travel ? '&date__lte=' . $time_travel : '') . '&score__wr=true');
$wr_data = json_decode($wr_data, true);

foreach ($games as $key => $data) {
    $full_name = _($data['full_name']);
    $full_names->{$data['short_name']} = $full_name;
}

foreach ($wr_data as $key => $data) {
    $score = $data['score'];
    $player = $data['player'];
    $date = $data['date'];
    $replay = $data['replay'];
    $video = $data['video'];
    $game = $data['category']['game'];
    $diff = $data['category']['difficulty'];
    $shot = $data['category']['shot'];
    if (!in_array($game, $games_seen)) {
        $wrs[$game] = [];
        $diffs_seen->{$game} = [];
        $shots_seen->{$game} = [];
        $overall->{$game} = 0;
        $diff_max->{$game} = (object) [];
        array_push($games_seen, $game);
    }
    if (!in_array($diff, $diffs_seen->{$game})) {
        $wrs[$game][$diff] = [];
        $diff_max->{$game}->{$diff} = [];
        array_push($diffs_seen->{$game}, $diff);
    }
    if (!in_array($shot, $shots_seen->{$game})) {
        $wrs[$game][$diff][$shot] = [];
        array_push($shots_seen->{$game}, $shot);
    }
    if (empty($wrs[$game][$diff][$shot]) || $score > $wrs[$game][$diff][$shot][0]) {
        $wrs[$game][$diff][$shot] = [$score, $player, $date];
        if (!isset($player_wrs->{$player})) {
            $player_wrs->{$player} = [];
        }
        array_push($player_wrs->{$player}, $game . $diff . $shot);
        if (!isset($player_games->{$player})) {
            $player_games->{$player} = [];
        }
        array_push($player_games->{$player}, $game);
    }
    if (!empty($replay)) {
        array_push($wrs[$game][$diff][$shot], $replay);
    } else {
        array_push($wrs[$game][$diff][$shot], '');
    }
    if (!empty($video)) {
        array_push($wrs[$game][$diff][$shot], $video);
    }
    if (empty($overall->{$game}) || $score >= $overall->{$game}['score']) {
        $overall->{$game} = $data;
    }
    if (empty($diff_max->{$game}->{$diff}) || $score >= $diff_max->{$game}->{$diff}['score']) {
        $diff_max->{$game}->{$diff} = $data;
        $diff_max->{$game}->{$diff}['shottype'] = $shot;
    }
}

function date_tl($date, string $lang) {
    if (empty($date) || $date == '') {
        return _('Unknown');
    }
    $tmp = preg_replace('/-/', '/', $date);
    $tmp = preg_split('/\//', $tmp);
    $day = str_pad($tmp[2], 2, '0', STR_PAD_LEFT);
    $month = str_pad($tmp[1], 2, '0', STR_PAD_LEFT);
    $year = $tmp[0];
    if ($lang == 'raw') { // raw YMD; used for sorting
        return $year . $month . $day;
    } else if ($lang == 'en_US') {
        return $month . '/' . $day . '/' . $year;
    } else if ($lang == 'ja_JP' || $lang == 'zh_CN') {
        return $year . '年' . $month . '月' . $day . '日';
    } else if ($lang == 'ru_RU' || $lang == 'de_DE') {
        return $day . '.' . $month . '.' . $year;
    } else { // en_GB || es_ES
        return $day . '/' . $month . '/' . $year;
    }
}

function format_lm(string $lm, string $lang) {
    $result = _('World records are current as of <span id="lm">%date</span>.');
    return str_replace('%date', date_tl($lm, $lang), $result);
}
?>
<div id='wrap' class='wrap'>
    <?php
        echo wrap_top();
        if ($layout == 'New') {
            echo '<noscript><p>' . _('<strong>Notice:</strong> this page requires JavaScript.') . ' ' . _('<a href="?layout=old">Click here to view the script-free version.</a>') . '</p></noscript>';
        }
    ?>
    <p id='description'><?php
        echo _('An accurate list of Touhou world records, updated every so often. ' .
        'Note that the player ranking at the bottom does not take into account how strong specific records are, '.
        'only numbers. The list does not include scene games as of now.');
    ?></p>
    <p id='clicktodl'><?php
        echo _('Click a score to download the corresponding replay, if there is one available. ') .
        _('All of the table columns are sortable.');
    ?></p>
    <p id='noreup'><?php
        echo _('The replays provided are <strong>not</strong> meant to be reuploaded to any replay uploading services.');
    ?></p>
    <p id='unver'><?php
        echo _('If you toggle Unverified Scores, this will show scores that are higher than the World Record, but lack replay or video proof.');
    ?></p>
    <p id='updaters'><?php echo _('For updates, you can contact <a href="https://bsky.app/profile/maribelhearn42.bsky.social" target="_blank">me</a> or <a href="https://www.youtube.com/@KirbyComment" target="_blank">KirbyComment</a>.') ?></p>
    <p id='history_source'><?php
        echo _('Historical records older than September 2024 were sourced from the Touhou WR History Repository, a publicly available dataset created and maintained by Nylilsa found at <a href="https://nylilsa.github.io/#/wr" target="_blank">Nylilsa\'s GitHub page</a>. Ongoing maintenance and expansion of the dataset are supported by the author through <a href="https://ko-fi.com/nylilsa">their Ko-fi</a>.');
    ?></p>
    <p id='last_modified'><?php echo (!empty($last_modified) ? format_lm($last_modified, $lang) : '') ?></p>
    <h2><?php echo _('Contents') ?></h2>
    <?php
        // With ?layout=old set, show links to all games and player search
        if ($layout == 'Old') {
            echo '<div class="contents">' .
            '<p><a href="#overall" class="overallrecords">' . _('Overall Records') . '</a></p>' .
            '<p><a href="#wrs" class="worldrecords">' . _('World Records') . '
            </a></p>';
            foreach ($games as $key => $data) {
                if ($data['short_name'] == 'UDoALG' || !property_exists($overall, $data['short_name'])) {
                    continue;
                }
                echo '<p><a href="#' . $data['short_name'] . '">' . $data['full_name'] . '</a></p>';
            }
            echo '<p><a id="playersearchlink" href="#player_search">' . _('Player Search') . '</a></p>';
            echo '<p><a href="#recent">' . _('Recent Records') . '</a></p>';
            echo '<p><a id="historylink" href="#history_old">' . _('History') . '</a></p>';
            echo '<p><a href="#players" class="playerranking">' . _('Player Statistics') . '</a></p></div>';
        }
        // With ?layout=old NOT set, show only section links
        else {
            echo '<div id="contents_new" class="contents">' .
            '<p><a href="#overall" class="overallrecords">' . _('Overall Records') . '</a></p>' .
            '<p><a href="#wrs" class="worldrecords">' . _('World Records') . '</a></p>' .
            '<p><a href="#player_search">' . _('Player Search') . '</a></p>' .
            '<p><a href="#recent" >' . _('Recent Records') . '</a></p>' .
            '<p><a href="#players" class="playerranking">' . _('Player Statistics') . '</a></p>' .
            '</div>';
        }
    ?>
    <form id='checkboxes' class='contents'>
        <p>
            <label for='recent_limit'><?php echo _('Number of Recent Records') ?></label>
            <input id='recent_limit' <?php if ($layout == 'Old') echo 'name="recent_limit"' ?> type='number' value='<?php echo (isset($_COOKIE['recent_limit']) ? $_COOKIE['recent_limit'] : 15) ?>' min=1>
        </p><p>
            <label for='time_travel'><?php echo _('Time Travel') ?></label>
            <input id='time_travel' <?php if ($layout == 'Old') echo 'name="time_travel"' ?> type='text'>
        </p><p>
            <input id='save_changes' <?php if ($layout == 'Old') { echo 'type="submit"'; } else { echo 'type="button"'; } ?> value='<?php echo _('Save Changes') ?>'>
        </p>
    </form>
    <div id='overall'>
        <h2><?php echo _('Overall Records') ?></h2>
        <div class='overflow_mobile'><table class='sortable'>
            <thead>
                <tr>
                    <th id='game_number' class='general_header'>#</th>
                    <th class='general_header'><?php echo _('Game') ?></th>
                    <th id='score' class='general_header'><?php echo _('Score') ?></th>
                    <th class='general_header'><?php echo _('Player') ?></th>
                    <th class='general_header'><?php echo _('Difficulty') ?></th>
                    <th class='general_header'><?php echo _('Shottype') ?></th>
                    <th class='general_header'><?php echo _('Replay') ?></th>
                    <th class='general_header'><?php echo _('Video') ?></th>
                    <th class='general_header date'><?php echo _('Date') ?></th>
                </tr>
            </thead>
            <tbody><?php
                foreach ($games as $key => $data) {
                    $game = $data['short_name'];
                    $num = $data['number'];
                    if ($game == 'UDoALG' || !property_exists($overall, $game)) {
                        continue;
                    }
                    $wr = $overall->{$game};
                    $score_text = number_format($wr['score'], 0, '.', ',');
                    if ($wr['score'] > $MAX_SCORE) {
                        $score_text = '<span class="cs">' . number_format($wr['score'], 0, '.', ',') . '<span class="tooltip truescore">' . _('Uncapped') . '</span></span> ';
                    }
                    echo '<tr id="' . $game . 'o"><td>' . ($num == 6.5 ? 6 : $num) . '</td><td class="' . $game . '">' . _($game) . '</td>';
                    echo '<td id="' . $game . 'overall0" data-sort="' . $wr['score'] . '">' . $score_text . '</td>';
                    if ($wr['score'] == 0) {
                        echo '<td id="' . $game . 'overall1">-</td>';
                        echo '<td id="' . $game . 'overall2">-</td>';
                        echo '<td id="' . $game . 'overall3">-</td>';
                    } else {
                        echo '<td id="' . $game . 'overall1"><a href="?player=' . urlencode($wr['player']) . '">' . $wr['player'] . '</a></td>';
                        echo '<td id="' . $game . 'overall2">' . $wr['category']['difficulty'] . '</td>';
                        echo '<td id="' . $game . 'overall3">' . _($wr['category']['shot']) . '</td>';
                    }
                    if (!empty($wr['replay'])) {
                        $chunks = preg_split('/\//', $wr['replay']);
                        $replay = '<a href="' . $wr['replay'] . '">' . $chunks[count($chunks) - 1] . '</a>';
                    } else {
                        $replay = '-';
                    }
                    if (!empty($wr['video'])) {
                        $video = '<a href="' . $wr['video'] . '" target="_blank">' . _('Link') . '</a>';
                    } else {
                        $video = '-';
                    }
                    echo '<td id="' . $game . 'overall4">' . $replay . '</td>';
                    echo '<td id="' . $game . 'overall5">' . $video . '</td>';
                    echo '<td id="' . $game . 'overall6" data-sort="' . date_tl($wr['date'], 'raw') . '">' . ($wr['score'] == 0 ? '-' : date_tl($wr['date'], $lang)) . '</td></tr>';
                }
			?></tbody>
        </table></div>
    </div>
    <h2 id='wrs'><?php echo _('World Records') ?></h2>
    <?php
        // With ?layout=old set, show classic all games layout
        if ($layout == 'Old') {
            $sheet = '_1';
            $diff_key = 'Easy';
            foreach ($wrs as $game => $obj) {
                if ($game == 'MoF' || $game == 'GFW') {
                    $sheet = '_2';
                    $diff_key = 'Easy';
                } else if ($game == 'StB' || $game == 'DS') {
                    $diff_key = '1';
                }
                echo '<div id="' . $game . '">';
                echo '<table id="' . $game . '_table" class="' . $game . 't' . ($game != 'HSiFS' ? ' sortable' : '') . '">' .
                '<caption><p><span id="' . $game . '_image_old" class="cover sheet' . $sheet . '"></span> ' . $full_names->{$game} . '</p></caption>' .
                '<thead><tr><th>' . shot_route($game) . '</th>';
                foreach ($obj as $diff => $shots) {
                    if ($game != 'GFW' || $diff != 'Extra') {
                        echo '<th>' . $diff . '</th>';
                    }
                }
                echo '</tr></thead><tbody>';
                if (array_key_exists($diff_key, $obj)) {
                    for ($i = 0; $i < sizeof($obj[$diff_key]); $i++) {
                        $shot = array_keys($obj[$diff_key])[$i];
                        echo '<tr><td>' . format_shot($game, $shot) . '</td>';
                        for ($j = 0; $j < sizeof($obj); $j++) {
                            $diff = array_keys($obj)[$j];
                            $shots = $obj[array_keys($obj)[$j]];
                            if (isset($shots[$shot])) {
                                $score = $shots[$shot][0];
                                $player = $shots[$shot][1];
                                $date = $shots[$shot][2];
                                $replay = $shots[$shot][3];
                                $video = empty($shots[$shot][4]) ? '' : $shots[$shot][4];
                            } else {
                                $score = 0;
                                $player = '';
                                $date = '';
                                $replay = '';
                                $video = '';
                            }
                            if ($game == 'GFW' && $diff == 'Extra') {
                                continue;
                            } else if ($game == 'HSiFS' && $diff == 'Extra') {
                                if (strpos($shot, 'Spring')) {
                                    $shot = substr($shot, 0, -6);
                                    $score_text = number_format($shots[$shot][0], 0, '.', ',');
                                    if (isset($_COOKIE['prefer_video']) && !empty($video)) {
                                        $score = '<a class="replay" href="' . $video . '" target="_blank">' . $score . '</a>';
                                        echo '<td rowspan="4">' . $score_text . '<span class="dl_icon"></span>';
                                    } else if (!empty($replay)) {
                                        $score = '<a class="replay" href="' . $replay . '">' . $score . '</a>';
                                        echo '<td rowspan="4">' . $score_text . '<span class="dl_icon"></span>';
                                    } else if (!empty($video)) {
                                        $score = '<a class="replay" href="' . $video . '" target="_blank">' . $score . '</a>';
                                        echo '<td rowspan="4">' . $score_text . '<span class="dl_icon"></span>';
                                    } else {
                                        echo '<td rowspan="4">' . $score_text;
                                    }
                                    echo '<br>by <em>' . $shots[$shot][1] . '</em><span class="dimgrey"><br>' . date_tl($shots[$shot][2], $lang) . '</span></td>';
                                }
                            } else {
                                if ($score >= $MAX_SCORE) {
                                    $score_text = '<span class="cs">' . number_format($score, 0, '.', ',') . '<span class="tooltip truescore">' . _('Uncapped') . '</span></span> ';
                                } else {
                                    $score_text = number_format($score, 0, '.', ',');
                                }
                                if (isset($_COOKIE['prefer_video']) && !empty($video)) {
                                    $score_text = '<a class="replay" href="' . $video . '" target="_blank">' . $score_text . '<span class="dl_icon"></span></a>';
                                } else if (!empty($replay)) {
                                    $score_text = '<a class="replay" href="' . $replay . '">' . $score_text . '<span class="dl_icon"></span></a>';
                                } else if (!empty($video)) {
                                    $score_text = '<a class="replay" href="' . $video . '" target="_blank">' . $score_text . '<span class="dl_icon"></span></a>';
                                }
                                if ($score == $overall->{$game}['score'] && $game != 'StB' && $game != 'DS') {
                                    $score_text = '<strong>' . $score_text . '</strong>';
                                }
                                if ($score == $diff_max->{$game}->{$diff}['score'] && $game != 'StB' && $game != 'DS') {
                                    $score_text = '<u>' . $score_text . '</u>';
                                }
                                if ($score == 0) {
                                    echo '<td></td>';
                                } else {
                                    echo '<td data-sort="' . $score . '">' . $score_text . '<br>by <em>' . $player . '</em><span class="dimgrey"><br>' . date_tl($date, $lang) . '</span></td>';
                                }
                            }
                        }
                        echo '</tr>';
                    }
                }
                if ($game == 'GFW') {
                    $score = number_format($obj['Extra']['A1'][0], 0, '.', ',');
                    if (!empty($replay)) {
                        $score = '<a class="replay" href="' .$replay . '">' . $score . '<span class="dl_icon"></span></a>';
                    }
                    echo '<tr><td>Extra</td><td colspan="4">' . $score . '<br>by <em>' . $obj['Extra']['A1'][1] .
                    '</em><span class="dimgrey"><br>' . date_tl($obj['Extra']['A1'][2], $lang) . '</span></td></tr>';
                }
                echo '</tbody></table></div>';
            }
        }
        // With ?layout=old NOT set, show game image layout
        else {
            echo '<div id="newlayout"><p id="clickgame">' . _('Click a game cover to show its list of world records.') . '</p>';
            $second_row = false;
            foreach ($games as $key => $data) {
                $game = $data['short_name'];
                if ($game == 'UDoALG') {
                    continue;
                }
                if ($game == 'MoF') {
                    $second_row = true;
                    echo !$is_mobile ? '<br>' : '';
                }
                if (!$second_row) {
                    echo '<span class="game_image"><span id="' . $game . '_image" class="game_img sheet_1"></span>' .
                    '<span class="full_name tooltip">' . $full_names->{$game} . '</span></span>';
                } else {
                    echo '<span class="game_image"><span id="' . $game . '_image" class="game_img sheet_2"></span>' .
                    '<span class="full_name tooltip">' . $full_names->{$game} . '</span></span>';
                }
            }
            echo '</div>';
        }
	?>
	<div id='wr_list'>
        <p id='fullname' class='center'></p>
        <div class='center'>
            <input id='unverified' type='checkbox'>
            <label id='label_unverified' for='unverified'><?php echo _('Unverified scores') ?></label>
            <br>
            <input id='toggle_video' type='checkbox'>
            <label id='label_video' for='toggle_video'><?php echo _('Link videos over replays') ?></label>
        </div>
        <div class='overflow_mobile'>
            <table id='world' class='sortable'>
                <thead id='world_thead'></thead>
                <tbody id='world_tbody'></tbody>
            </table>
        </div>
        <h3><?php echo _('History') ?></h3>
        <div id='history'>
            <div class='center'>
                <label for='history_category'><?php echo _('Browse History') ?></label>
                <select id='history_category'>
                    <option value=''>...</option>
                </select>
            </div>
        </div>
        <div id='history_list' class='overflow_mobile'>
            <p id='no_history'><?php echo _('No history available.') ?></p>
            <table id='history_table' class='sortable'>
                <thead id='history_thead'>
                    <tr>
                        <th class='general_header'><?php echo _('Score') ?></th>
                        <th class='general_header'><?php echo _('Player') ?></th>
                        <th class='general_header'><?php echo _('Shottype') ?></th>
                        <th class='general_header'><?php echo _('Replay') ?></th>
                        <th class='general_header'><?php echo _('Video') ?></th>
                        <th class='general_header'><?php echo _('Date') ?></th>
                    </tr>
                </thead>
                <tbody id='history_tbody'></tbody>
            </table>
        </div>
	</div>
    <div id='player_search'>
		<h2><?php echo _('Player Search') ?></h2>
        <p id='playerwrs' class='center'><?php echo _('Choose a player name from the menu below to show their WRs.') ?></p>
        <input id='former' type='checkbox'>
        <label id='label_former' for='former'><?php echo _('Include former WRs') ?></label>
        <div class='center'>
            <label for='player'><?php echo _('Player') ?></label>
            <input id='player' type='text'>
            <label class='hidden' for='search'><?php echo _('Search') ?></label>
            <select id='search'>
                <option value=''>...</option>
                <?php
                    $players = curl_get($API_BASE . '/api/v1/replay/players/?type=Score&region=Eastern&historical=true' . ($time_travel ? '&date__lte=' . $time_travel : ''));
                    $players = json_decode($players, true);
                    $players = $players['score'];
                    natcasesort($players);
                    foreach ($players as $key => $player) {
                        echo '<option value="' . $player . '">' . $player . '</option>';
                    }
                ?>
            </select>
        </div>
    </div>
    <p id='player_loading' class='center'><?php echo _('Loading...') ?></p>
    <p id='empty_results' class='center'><?php echo _('That player only holds former WRs.'); ?></p>
	<div id='player_list' class='overflow_mobile'>
		<table class='sortable'>
			<thead id='player_thead'>
                <tr>
                    <th class='general_header'><?php echo _('Category')  ?></th>
                    <th class='general_header'><?php echo _('Score') ?></th>
                    <th class='general_header'><?php echo _('Shottype') ?></th>
                    <th class='general_header'><?php echo _('Replay') ?></th>
                    <th class='general_header'><?php echo _('Video') ?></th>
                    <th class='general_header'><?php echo _('Date') ?></th>
                </tr>
            </thead>
			<tbody id='player_tbody'></tbody>
			<tfoot id='player_tfoot'>
                <tr>
                    <td colspan='6'></td>
                </tr>
                <tr class='irregular_tr'>
                    <td><?php echo _('Total') ?></td>
                    <td id='player_sum' colspan='5'></td>
                </tr>
            </tfoot>
		</table>
	</div>
    <div id='recent'>
        <h2><?php echo _('Recent Records') ?></h2>
        <div class='overflow_mobile'>
            <table class='sortable'>
                <thead id='recenthead'><tr>
                    <th class='general_header'><?php echo _('Category')  ?></th>
                    <th class='general_header'><?php echo _('Score') ?></th>
                    <th class='general_header'><?php echo _('Player') ?></th>
                    <th class='general_header'><?php echo _('Replay') ?></th>
                    <th class='general_header'><?php echo _('Video') ?></th>
                    <th class='general_header'><?php echo _('Date') ?></th>
                </tr></thead>
                <tbody id='recentbody'><?php
                    $recent = curl_get($API_BASE . '/api/v1/replay/?limit=' . $RECENT_LIMIT . '&ordering=-date,-score&type=Score&region=Eastern&verified=true&historical=true' . ($time_travel ? '&date__lte=' . $time_travel : ''));
                    $recent = json_decode($recent, true);
                    $recent = $recent['results'];
                    foreach ($recent as $key => $data) {
                        $date = date_tl($data['date'], $lang);
                        $date_raw = date_tl($data['date'], 'raw');
                        if (empty($data['replay'])) {
                            $replay = '-';
                        } else {
                            $chunks = preg_split('/\//', $data['replay']);
                            $replay = '<a href="' . $data['replay'] . '">' . $chunks[count($chunks) - 1] . '</a>';
                        }
                        if (empty($data['video'])) {
                            $video = '-';
                        } else {
                            $video = '<a href="' . $data['video'] . '">' . _('Link') . '</a>';
                        }
                        echo '<tr>';
                        echo '<td class="' . $data['category']['game'] . 'p">' . _($data['category']['game']) . _(' ') . _($data['category']['difficulty']) . _(' ') . _($data['category']['shot']) . '</td>';
                        echo '<td data-sort="' . number_format($data['score'], 0, '', '') . '">' . number_format($data['score'], 0, '.', ',') . '</td>';
                        echo '<td><a href="?player=' . urlencode($data['player']) . '">' . $data['player'] . '</a></td>';
                        echo '<td>' . $replay . '</td>';
                        echo '<td>' . $video . '</td>';
                        echo '<td data-sort="' . $date_raw . '">' . $date . '</td>';
                        echo '</tr>';
                    }
                ?></tbody>
            </table>
        </div>
    </div>
    <div><?php
        // With ?layout=old set, show old-style history section
        if ($layout == 'Old') {
            echo '<div id="history_old"><h2>' . _('History') . '</h2><div class="center">';
            echo '<label for="history_category_old">' . _('Category') . '</label><select id="history_category_old">';
            echo '<option value="">...</option>';
            $categories = curl_get($API_BASE . '/api/v1/category/?type=Score&region=Eastern&historical=true' . ($time_travel ? '&release_date__lte=' . $time_travel : '') . '&ordering=game,difficulty,shot');
            if (strpos($categories, 'Internal Server Error') === false) {
                $categories = json_decode($categories, true);
                foreach ($categories as $key => $category) {
                    $category_val = $category['game'] . ' ' . $category['difficulty'] . ' ' . $category['shot'];
                    $category_str = _($category['game']) . _(' ') . _($category['difficulty']) . _(' ') . _($category['shot']);
                    echo '<option value="' . $category_val . '">' . $category_str . '</option>';
                }
            }
            echo '</select></div></div>';
            echo '<div id="history_list_old" class="overflow_mobile"><p id="no_history_old">' . _('No history available.') . '</p>';
            echo '<table id="history_table_old" class="sortable"><thead><tr>';
            echo '<th class="general_header">' . _('Score') . '</th>';
            echo '<th class="general_header">' . _('Player') . '</th>';
            echo '<th class="general_header">' . _('Shottype') . '</th>';
            echo '<th class="general_header">' . _('Replay') . '</th>';
            echo '<th class="general_header">' . _('Video') . '</th>';
            echo '<th class="general_header">' . _('Date') . '</th>';
            echo '</tr></thead><tbody id="history_tbody_old"></tbody></table></div>';
        }
    ?></div>
    <div id='players'>
        <h2><?php echo _('Player Statistics') ?></h2>
        <table id='ranking' class='sortable'>
            <thead>
                <tr>
					<th class='general_header no-sort'>#</th>
                    <th class='general_header'><?php echo _('Player') ?></th>
                    <th id='number_of_wrs' class='general_header sorttable_numeric'><?php echo _('No. of WRs') ?></th>
                    <th id='differentgames' class='general_header'><?php echo _('Different games') ?></th>
                </tr>
            </thead>
            <tbody><?php
                function compare_func($a, $b) {
                    return $a[1] < $b[1];
                }
                $player_wrs_arr = [];
                foreach ($player_wrs as $player => $count) {
                    array_push($player_wrs_arr, [$player, count(array_unique($count))]);
                }
                usort($player_wrs_arr, 'compare_func');
                foreach ($player_wrs_arr as $key => $arr) {
                    $player = $arr[0];
                    $count = $arr[1];
                    $player_games->{$player} = count(array_unique($player_games->{$player}));
                    echo '<tr><td></td>';
                    echo '<td><a href="?player=' . urlencode($player) . '">' . $player . '</a></td>';
                    echo '<td data-sort="' . $count . '">' . $count . '</td>';
                    echo '<td data-sort="' . $player_games->{$player} . '">' . $player_games->{$player} . '</td></tr>';
                }
            ?></tbody>
        </table>
    </div>
    <footer><strong><a href='#top'><?php echo _('Back to Top') ?></a></strong></footer>
	<input id='wrdata' type='hidden' value='<?php
		$wrdata = '{';
        foreach ($wrs as $game => $obj) {
			$wrdata .= '"' . $game . '":{';
			foreach ($obj as $diff => $shots) {
			    $wrdata .= '"' . $diff . '":{';
			    foreach ($shots as $shot => $data) {
                    $wrdata .= '"' . $shot . '":' . $data[0] . ',';
                }
			    $wrdata = substr($wrdata, 0, -1) . '},';
			}
			$wrdata = substr($wrdata, 0, -1) . '},';
		}
		echo substr($wrdata, 0, -1) . '}';
	?>'>
	<input id='diffs' type='hidden' value='<?php
		$diffs = '{';
		foreach ($games_seen as $key => $game) {
            if ($game == 'UDoALG') {
                continue;
            }
			$diffs .= '"' . $game . '":[';
			foreach ($diffs_seen->{$game} as $key => $diff) {
				$diffs .= '"' . $diff . '",';
			}
			$diffs = substr($diffs, 0, -1) . '],';
		}
		echo substr($diffs, 0, -1) . '}';
	?>'>
	<input id='shots' type='hidden' value='<?php
		$shots = '{';
		foreach ($games_seen as $key => $game) {
			$shots .= '"' . $game . '":[';
			foreach ($shots_seen->{$game} as $key => $shot) {
                if ($game == 'HSiFS' && strlen($shot) <= 6) {
                    continue;
                }
				$shots .= '"' . $shot . '",';
			}
			$shots = substr($shots, 0, -1) . '],';
		}
		echo substr($shots, 0, -1) . '}';
	?>'>
</div>
