<?php
global $API_BASE;
global $is_mobile;
$BANNED_CHARS = ['Reimu', 'Marisa', 'Sanae', 'Seiran', 'Biten', 'Enoko', 'Chiyari']; // Touhou 19 UDoALG
$PC98_LNN = ['HRtP', 'SoEW', 'LLS', 'MS'];
$WINDOWS_LNN = ['EoSD', 'PCB', 'IN', 'MoF', 'SA', 'UFO', 'GFW', 'TD', 'DDC', 'LoLK', 'HSiFS', 'WBaWC', 'UM', 'FW'];
$pvp = ['PoDD', 'UDoALG'];
$ALL_LNN = array_merge($PC98_LNN, $WINDOWS_LNN);
$RECENT_LIMIT = isset($_COOKIE['recent_limit']) ? max(intval($_COOKIE['recent_limit']), 1) : 15;
$include_vs = (isset($_COOKIE['include_vs']) ? true : false);
$time_travel = (isset($_COOKIE['time_travel']) ? $_COOKIE['time_travel'] : false);
$time_travel = (!empty($_GET['time_travel']) ? $_GET['time_travel'] : $time_travel);
$layout = (isset($_GET['layout']) ? 'Old' : 'New');

$last_modified = curl_get($API_BASE . '/api/v1/replay/?ordering=-date&date__isnull=False&type=LNN&limit=1' . ($time_travel ? '&date__lte=' . $time_travel : ''));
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
$games = curl_get($API_BASE . '/api/v1/game/' . ($time_travel ? '?release_date__lte=' . $time_travel : ''));
$games = json_decode($games, true);
$number_of_lnns = (object) [];
$number_of_players = (object) [];
$player_lnns = (object) [];
$player_games = (object) [];
$full_names = (object) [];
$game_nums = (object) [];
$total_players = 0;
$missing_runs = 0;

if ($include_vs !== false) {
    $PC98_LNN = ['HRtP', 'SoEW', 'PoDD', 'LLS', 'MS'];
    $WINDOWS_LNN = ['EoSD', 'PCB', 'IN', 'MoF', 'SA', 'UFO', 'GFW', 'TD', 'DDC', 'LoLK', 'HSiFS', 'WBaWC', 'UM', 'UDoALG', 'FW'];
    $ALL_LNN = array_merge($PC98_LNN, $WINDOWS_LNN);
}

foreach ($games as $key => $data) {
    $full_name = _($data['full_name']);
    $game_nums->{$data['short_name']} = $data['number'];
    $full_names->{$data['short_name']} = $full_name;
}

function lnn_type(string $game, string $lang) {
    switch ($game) {
        case 'PCB': return _('No. of LNNNs');
        case 'IN': return _('No. of LNNFSs');
        case 'UFO': return _('No. of LNN(N)s');
        case 'TD': return _('No. of LNNNs');
        case 'HSiFS': return _('No. of LNNNs');
        case 'WBaWC': return _('No. of LNNNNs');
        case 'UM': return _('No. of LNNNs');
        case 'FW': return _('No. of LNNNs');
        default: return _('No. of LNNs');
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
    $result = _('LNNs are current as of <span id="lm">%date</span>.');
    return str_replace('%date', date_tl($lm, $lang), $result);
}

function player_sort(string $a, string $b) {
    return strip_tags($a) <=> strip_tags($b);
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
        echo _('A list of Touhou Lunatic No Miss No Bomb (LNN) runs, updated every so often. ' .
        'For every shottype in a game, tables will tell you which players have done an LNN with it, if any. ' .
        'If a player has multiple LNNs for one particular shottype, those are not factored in.');
	?></p>
    <?php
        // With ?layout=old set, link opens modal using script
        if ($layout == 'Old') {
            echo '<p><a id="information_link" href="#information">' . _('Click here to view further information and guidelines for this page.') . '</a></p>';
        }
        // With ?layout=old NOT set, link goes to bottom of page
        else {
            echo '<p><a id="information_link" href="#">' . _('Click here to view further information and guidelines for this page.') . '</a></p>';
        }
    ?>
    <p id='last_modified'><?php echo (!empty($last_modified) ? format_lm($last_modified, $lang) : '') ?></p>
    <h2><?php echo _('Contents') ?></h2>
    <?php
        // With ?layout=old set, show links to all games and player search
        if ($layout == 'Old') {
            echo '<div class="contents"><p><a href="#lnns">' . _('LNN Lists') . '</a></p>';
            foreach ($games as $key => $data) {
                echo '<p><a href="#' . $data['short_name'] . '">' . $data['full_name'] . '</a></p>';
            }
            echo '<p><a id="searchlink" href="#search">' . _('Search') .
            '</a></p><p><a href="#recent">' . _('Recent LNNs') .
            '</a></p><p><a href="#overall">' . _('Overall Count') .
            '</a></p><p><a href="#players">' . _('Player Statistics') .
            '</a></p></div>';
        }
        // With ?layout=old NOT set, show only section links
        else {
            echo '<div id="contents_new" class="contents"><p><a href="#lnns" class="lnns">' . _('LNN Lists') .
            '</a></p><p><a href="#search">' . _('Search') .
            '</a></p><p><a href="#recent">' . _('Recent LNNs') .
            '</a></p><p><a href="#overall">' . _('Overall Count') .
            '</a></p><p><a href="#players">' . _('Player Statistics') .
            '</a></p></div>';
        }
    ?>
    <form id='checkboxes' class='contents'>
        <p>
            <label for='recent_limit'><?php echo _('Number of Recent LNNs') ?></label>
            <input id='recent_limit' <?php if ($layout == 'Old') echo 'name="recent_limit"' ?> type='number' value='<?php echo (isset($_COOKIE['recent_limit']) ? $_COOKIE['recent_limit'] : 15) ?>' min=1>
        </p><p>
            <label for='time_travel'><?php echo _('Time Travel') ?></label>
            <input id='time_travel' <?php if ($layout == 'Old') echo 'name="time_travel"' ?> type='text'>
        </p><?php if ($layout == 'Old') {
            echo '<p><label for="include_vs">' . _('Include Versus games') . '</label>';
            echo '<input id="include_vs" name="include_vs" type="checkbox" value="true"' . ($include_vs !== false ? ' checked' : '') . '></p>';
        } ?><p>
            <input id='save_changes' <?php if ($layout == 'Old') { echo 'type="submit"'; } else { echo 'type="button"'; } ?> value='<?php echo _('Save Changes') ?>'>
        </p>
    </form>
    <h2 id='lnns'><?php echo _('LNN Lists') ?></h2>
    <?php
        // With ?layout=old set, show classic all games layout
        $sheet = '_1';
        $lnn = curl_get($API_BASE . '/api/v1/replay/?ordering=game,shot&type=LNN' . ($time_travel ? '&date__lte=' . $time_travel : ''));
        $games_seen = [];
        $shots_seen = (object) [];
        $lnn = json_decode($lnn, true);
        foreach ($lnn as $key => $data) {
            $player = $data['player'];
            $game = $data['category']['game'];
            $shot = $data['category']['shot'];
            $route = $data['category']['route'];
            if ($game == 'MoF' || $game == 'GFW') {
                $sheet = '_2';
            }
            if (!in_array($game, $games_seen)) {
                if ($include_vs === false && in_array($game, $pvp)) {
                    continue;
                }
                if (!empty($games_seen)) {
                    $players_shot = array_unique($players_shot);
                    sort($players_shot);
                    if ($layout == 'Old') echo '<td>' . count($players_shot) . '</td><td>' . implode(', ', $players_shot) . '</td></tr>';
                    $prev_game = end($games_seen);
                    $number_of_lnns->{$prev_game} = count($players_game);
                    $players_game = array_unique($players_game);
                    $number_of_players->{$prev_game} = count($players_game);
                    sort($players_game);
                    if ($layout == 'Old') echo '</tbody><tfoot><tr><td class="foot">' . _('Overall') . '</td><td class="foot">' . $number_of_lnns->{$prev_game} . ' (' . $number_of_players->{$prev_game} . ')</td>' .
                    '<td class="foot">' . implode(', ', $players_game) . '</td></tr></tfoot></table></div>';
                }
                array_push($games_seen, $game);
                $shots_seen->{$game} = [];
                $players_game = [];
                if ($layout == 'Old') echo '<div id="' . $game . '"><p><table id="' . $game . 't" class="' . $game . 't">' .
                '<caption><span id="' . $game . '_image_old" class="cover sheet' . $sheet . '"></span> ' . $full_names->{$game} . '</caption>' .
                '<thead><tr><th class="general_header">' . shot_route($game) . '</th>' .
                '<th class="general_header nowrap">' . lnn_type($game, $lang) . '<br>' . _('(Different players)') . '</th>' .
                '<th class="general_header">' . _('Players') . '</tr></thead><tbody>';
            }
            if (!in_array($shot, $shots_seen->{$game})) {
                if (!empty($shots_seen->{$game})) {
                    $players_shot = array_unique($players_shot);
                    usort($players_shot, 'player_sort');
                    if ($layout == 'Old') echo '<td>' . (count($players_shot) == 1 && $game == 'UDoALG' ? '-' : count($players_shot)) . '</td><td>' . implode(', ', $players_shot) . '</td></tr>';
                }
                array_push($shots_seen->{$game}, $shot);
                $players_shot = [];
                if ($layout == 'Old') echo '<tr><td class="nowrap">' . format_shot($game, $shot) . '</td>';
            }
            if ($include_vs !== false || !in_array($game, $pvp)) {
                if (!isset($player_lnns->{$player})) {
                    $player_lnns->{$player} = 1;
                    $player_games->{$player} = [$game];
                    $total_players += 1;
                } else {
                    $player_lnns->{$player} += 1;
                    array_push($player_games->{$player}, $game);
                }
            }
            if ($route == 'UFOs') {
                // add player to the list (with UFOs)
                array_push($players_shot, $player . ' (UFOs)');
            }
            else if ($route == 'Gold' || $route == 'NoToken') {
                // if player is already listed, replace listing with gold listing or no token listing
                if (array_search('<span>' . $player . '</span>', $players_shot)) {
                    unset($players_shot[array_search('<span>' . $player . '</span>', $players_shot)]);
                    unset($players_game[array_search($player, $players_game)]);
                }
                array_push($players_shot, '<span class="' . strtolower($route) . '">' . $player . '</span>');
                array_push($players_game, $player);
                $player_lnns->{$player} -= 1;
            }
            else if (!array_search('<span class="gold">' . $player . '</span>', $players_shot) && !array_search('<span class="notoken">' . $player . '</span>', $players_shot)) {
                // add player to the list (if not already listed with gold or no tokens)
                array_push($players_shot, '<span>' . $player . '</span>');
            }
            if ($player != '-' && !array_search('<span class="gold">' . $player . '</span>', $players_shot) && !array_search('<span class="notoken">' . $player . '</span>', $players_shot)) {
                // avoid adding duplicate GFW LNNs (regular + gold) or duplicate WBaWC LNNNNs (regular + no tokens) to the count
                array_push($players_game, $player);
            }
            if (empty($data['replay']) && empty($data['video'])) {
                $missing_runs += 1;
            }
        }
        $players_shot = isset($players_shot) ? array_unique($players_shot) : [];
        usort($players_shot, 'player_sort');
        if ($layout == 'Old' && isset($game)) echo '<td>' . count($players_shot) . '</td><td>' . implode(',', $players_shot) . '</td></tr>';
        if (isset($game)) {
            $number_of_lnns->{$game} = count($players_game);
            $players_game = array_unique($players_game);
            $number_of_players->{$game} = count($players_game);
            sort($players_game);
        }
        if ($layout == 'Old' && isset($game)) {
            echo '</tbody><tfoot><tr><td class="foot">' . _('Overall') . '</td><td class="foot">' . $number_of_lnns->{$game} . ' (' . $number_of_players->{$game} . ')</td>' .
            '<td class="foot">' . implode(', ', $players_game) . '</td></tr></tfoot></table></div>';
        }

        // With ?layout=old NOT set, show game image layout
        if ($layout == 'New') {
            echo '<div id="newlayout"><p id="clickgame">' . _('Click a game cover to show its list of LNNs.') . '</p>';
            echo '<p><input id="showversus1" type="checkbox"><label id="label_versus1" for="showversus1">' . _('Include Versus games') . '</label></p>';
            $second_row = false;
            foreach ($games as $key => $data) {
                $game = $data['short_name'];
                if ($include_vs === false && in_array($game, $pvp)) {
                    continue;
                }
                if ($game == 'PoFV') {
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
            if ($include_vs === false) {
                echo '<br><br>';
                foreach ($pvp as $key => $game) {
                    if (!property_exists($full_names, $game)) {
                        continue;
                    }
                    echo '<span class="game_image"><span id="' . $game . '_image" class="game_img ' . ($game == 'UDoALG' ? 'sheet_2' : 'sheet_1') . '"></span>' .
                    '<span class="full_name tooltip">' . $full_names->{$game} . '</span></span>';
                }
            }
            echo '</div>';
            echo '<div id="lnn_list"><p id="fullname" class="center"></p><table id="lnn_table">';
            echo '<thead id="lnn_thead"><tr><th id="lnn_shotroute" class="general_header">' . _('Shottype') . '</th>';
            echo '<th class="general_header nowrap"><span id="lnn_restrictions"></span><br>' . _('(Different players)') . '</th>';
            echo '<th class="general_header">' . _('Players') . '</th>';
            echo '</tr></thead><tbody id="lnn_tbody"></tbody><tfoot id="lnn_tfoot"><tr>';
            echo '<td id="lnn_overall" class="foot">' . _('Overall') . '</td><td id="count" class="foot"></td><td id="total" class="foot"></td></tr></tfoot></table>';
            echo '</div>';
        }
    ?>
    <div id='search'>
        <h2><?php echo _('Search'); ?></h2>
		<p id='playerlnns'><?php echo _('Choose a player or category from the menus below to show their LNNs.') ?></p>
        <div id='player_search' class='center'>
            <label for='player'><?php echo _('Player') ?></label>
            <input id='player' type='text'>
            <label class='search_label' for='search_player'><?php echo _('Search') ?></label>
            <select id='search_player'>
                <option value=''>...</option>
                <?php
                    $players = curl_get($API_BASE . '/api/v1/replay/players/?type=LNN' . ($time_travel ? '&date__lte=' . $time_travel : ''));
                    $players = json_decode($players, true);
                    $players = $players['lnn'];
                    natcasesort($players);
                    foreach ($players as $key => $player) {
                        if ($player == '-') {
                            continue;
                        }
                        echo '<option value="' . $player . '">' . $player . '</option>';
                    }
                ?>
            </select>
        </div>
        <div id='category_search' class='center'>
            <label for='category'><?php echo _('Category') ?></label>
            <input id='category' type='text'>
            <label class='search_label' for='search_category'><?php echo _('Search') ?></label>
            <select id='search_category'>
                <option value=''>...</option>
                <?php
                    $categories = curl_get($API_BASE . '/api/v1/category/?type=LNN&region=Eastern' . ($time_travel ? '&release_date__lte=' . $time_travel : '') . '&ordering=game,shot,route');
                    $categories = json_decode($categories, true);
                    foreach ($categories as $key => $category) {
                        $game = $category['game'];
                        $shot = $category['shot'];
                        $route = $category['route'];
                        if ($game == 'UDoALG' && in_array($shot, $BANNED_CHARS) || $route == 'Gold' || $route == 'NoToken') {
                            continue;
                        }
                        if (property_exists($shots_seen, $game) && !in_array($shot, $shots_seen->{$game})) {
                            array_push($shots_seen->{$game}, $shot);
                        }
                        $category_id = $game . ' ' . $shot;
                        $category_name = _($game) . ' ' . _($shot);
                        if (!empty($route)) {
                            $category_id .= ' ' . $route;
                            $category_name .= ' ' . _($route);
                        }
                        echo '<option value="' . $category_id . '">' . $category_name . '</option>';
                    }
                ?>
            </select>
        </div>
    </div>
    <p id='search_loading' class='center'>Loading...</p>
	<div id='search_results' class='overflow_mobile'>
		<table id='search_table' class='sortable asc'>
			<thead id='search_thead'><tr>
                <th id='first_header' class='general_header'><?php echo _('Game') ?></th>
                <th id='second_header' class='general_header'><?php echo _('Shottype') ?></th>
                <th class='general_header'><?php echo _('Score') ?></th>
                <th class='general_header'><?php echo _('Replay') ?></th>
                <th class='general_header'><?php echo _('Video') ?></th>
                <th class='general_header'><?php echo _('Date') ?></th>
            </tr></thead>
			<tbody id='search_tbody'></tbody>
			<tfoot id='search_tfoot'>
                <tr>
                    <td colspan='6'></td>
                </tr>
                <tr class='irregular_tr'>
                    <td><?php echo _('Total') ?></td>
                    <td id='search_sum' colspan='5'></td>
                </tr>
            </tfoot>
		</table>
	</div>
    <p id='empty_player' class='center'><?php echo _('No such player.'); ?></p>
    <p id='empty_category' class='center'><?php echo _('There are currently no LNNs in that category.'); ?></p>
    <div id='recent'>
        <h2><?php echo _('Recent LNNs') ?></h2>
        <table class='sortable'>
            <thead id='recenthead'><tr>
                <th class='general_header'><?php echo _('Category')  ?></th>
                <th class='general_header'><?php echo _('Player') ?></th>
                <th class='general_header no_mobile'><?php echo _('Replay') ?></th>
                <th class='general_header'><?php echo _('Video') ?></th>
                <th class='general_header'><?php echo _('Date') ?></th>
            </tr></thead>
            <tbody id='recentbody'><?php
                $recent = curl_get($API_BASE . '/api/v1/replay/?limit=' . $RECENT_LIMIT . '&ordering=-date&date__isnull=False&type=LNN' . ($time_travel ? '&date__lte=' . $time_travel : ''));
                $recent = json_decode($recent, true);
                $recent = $recent['results'];
                foreach ($recent as $key => $data) {
                    if (empty($data['date'])) {
                        continue;
                    }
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
                    if (empty($data['category']['route'])) {
                        $route = '';
                    } else {
                        $route = _(' ') . _($data['category']['route']);
                    }
                    echo '<tr>';
                    echo '<td class="' . $data['category']['game'] . 'p">' . _($data['category']['game']) . _(' ') . _($data['category']['shot'])  . $route . '</td>';
                    echo '<td><a href="?player=' . urlencode($data['player']) . '">' . $data['player'] . '</a></td>';
                    echo '<td class="no_mobile">' . $replay . '</td>';
                    echo '<td>' . $video . '</td>';
                    echo '<td data-sort="' . $date_raw . '">' . $date . '</td>';
                    echo '</tr>';
                }
            ?></tbody>
        </table>
    </div>
    <div id='overall'>
        <h2><?php echo _('Overall Count'); ?></h2>
        <?php if ($layout == 'New') {
            echo '<div class="center"><input id="showversus2" type="checkbox">';
            echo '<label id="label_versus2" for="showversus2">' . _('Include Versus games') . '</label></div>';
        } ?>
        <table class='sortable'>
            <thead>
                <tr>
                    <th class='general_header'>#</th>
                    <th class='general_header'><?php echo _('Game') ?></th>
                    <th class='general_header'><?php echo _('No. of LNNs') ?></th>
                    <th class='general_header'><?php echo _('Different players') ?></th>
                </tr>
            </thead>
            <tbody id='overallbody'>
                <?php
                    $total_lnns = 0;
                    if (!empty($number_of_lnns)) {
                        foreach ($number_of_lnns as $game => $count) {
                            if ($include_vs === false && in_array($game, $pvp)) {
                                continue;
                            }
                            if ($game_nums->{$game} < 6 || $count > 0) {
                                echo '<tr><td>' . ($game_nums->{$game} == 6.5 ? 6 : $game_nums->{$game}) . '</td><td class="' . $game . '">' . _($game) . '</td>';
                                echo '<td>' . $number_of_lnns->{$game} . '</td><td>' . $number_of_players->{$game} . '</td></tr>';
                                $total_lnns += $number_of_lnns->{$game};
                            }
                        }
                    }
                ?>
            </tbody>
            <tfoot>
                <tr>
                    <td class='foot' colspan='2'><?php echo _('Overall') ?></td>
                    <td id='total_lnns' class='foot'><?php echo $total_lnns ?></td>
                    <td id='total_players' class='foot'><?php echo $total_players ?></td>
                </tr>
                <?php
                    if ($layout == 'Old') {
                        echo '<tr><td colspan="2">' . _('Replays') . '</td><td colspan="2">' . ($total_lnns - $missing_runs) . '</td></tr>';
                    }
                ?>
            </tfoot>
        </table>
    </div>
    <div id='players'>
        <h2><?php echo _('Player Statistics') ?></h2>
        <?php if ($layout == 'New') {
            echo '<div class="center"><input id="showversus3" type="checkbox">';
            echo '<label id="label_versus3" for="showversus3">' . _('Include Versus games') . '</label></div>';
        } ?>
        <table id='ranking' class='sortable'>
            <thead>
                <tr>
                    <th class='general_header no-sort'>#</th>
                    <th class='general_header'><?php echo _('Player'); ?></th>
                    <th id='number_of_lnns' class='general_header'><?php echo _('No. of LNNs'); ?></th>
                    <th class='general_header'><?php echo _('Games LNN\'d'); ?></th>
                </tr>
            </thead>
            <tbody id='rankingbody'>
                <?php
                    function compare_func($a, $b) {
                        return $a[1] < $b[1];
                    }
                    $player_lnns_arr = [];
                    foreach ($player_lnns as $player => $count) {
                        array_push($player_lnns_arr, [$player, $count]);
                    }
                    usort($player_lnns_arr, 'compare_func');
                    foreach ($player_lnns_arr as $key => $arr) {
                        $player = $arr[0];
                        $count = $arr[1];
                        $gamecount = count(array_unique($player_games->{$player}));
                        if ($player == '-') {
                            continue;
                        }
                        if ($gamecount > $count) {
                            $count += 1;
                        }
                        $game_lnns = array_intersect($PC98_LNN, $player_games->{$player}) == $PC98_LNN ? $gamecount . _(' (All PC-98)') : $gamecount;
                        $game_lnns = array_intersect($WINDOWS_LNN, $player_games->{$player}) == $WINDOWS_LNN ? $gamecount . _(' (All Windows)') : $game_lnns;
                        $game_lnns = array_intersect($ALL_LNN, $player_games->{$player}) == $ALL_LNN ? $gamecount . _(' (All Games)') : $game_lnns;
                        echo '<tr><td></td>';
                        echo '<td><a href="?player=' . urlencode($player) . '">' . $player . '</a></td>';
                        echo '<td data-sort="' . $count . '">' . $count . '</td>';
                        echo '<td data-sort="' . $gamecount . '">' . $game_lnns . '</td></tr>';
                    }
                ?>
            </tbody>
        </table>
    </div>
    <footer><strong><a href='#top'><?php echo _('Back to Top'); ?></a></strong></footer>
	<input id='shots' type='hidden' value='<?php
		$shots = '{';
		foreach ($games_seen as $key => $game) {
			$shots .= '"' . $game . '":[';
			foreach ($shots_seen->{$game} as $key => $shot) {
                if ($game == 'UDoALG' && in_array($shot, $BANNED_CHARS)) {
                    continue;
                }
				$shots .= '"' . $shot . '",';
			}
			$shots = substr($shots, 0, -1) . '],';
		}
		echo substr($shots, 0, -1) . '}';
	?>'>
<?php
    // With ?layout=old set, show modal as a part of the page
    if ($layout == 'Old') {
        echo '<div id="information">';
    }
    // With ?layout=old NOT set, keep modal hidden until link clicked
    else {
        echo '</div><div id="modal">';
        echo '<div class="modal_inner">';
    }
    echo '<h2>' . _('Information') . '</h2>';
    echo '<p>' . _('This is an unofficial, community-maintained website.') . '</p>';
    echo '<p>' . _('In general, you need to upload a replay or a video to an online platform for an LNN clear to be accepted on the website, ' .
        'for example <a href="https://www.silentselene.net">Silent Selene</a> for replays or <a href="https://www.youtube.com">YouTube</a> for videos. ' .
        'Streaming to a live streaming platform like <a href="https://twitch.tv">Twitch</a> is also accepted, provided that the VOD is not deleted. ' .
        'Exceptions may be made on a case-by-case basis.') . '</p>
    <p>' . _('Extra conditions are required for certain games. These conditions are as follows:') . '</p>';
    echo '<table><thead><tr><th>' . _('Game') . '</th><th>' . _('Condition') . '</th></tr></thead>';
    echo '<tbody><tr>';
    echo '<td>' . _('Touhou 7 - Perfect Cherry Blossom') . '</td>';
    echo '<td>' . _('No Border Breaks') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 8 - Imperishable Night') . '</td>';
    echo '<td>' . _('All Spells Captured') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 12 - Undefined Fantastic Object') . '</td>';
    echo '<td>' . _('No UFO Summons*') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 13 - Ten Desires') . '</td>';
    echo '<td>' . _('No Trance') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 16 - Hidden Star in Four Seasons') . '</td>';
    echo '<td>' . _('No Release') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 17 - Wily Beast and Weakest Creature') . '</td>';
    echo '<td>' . _('No Berserk Roar, No Roar Breaks') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 18 - Unconnected Marketeers') . '</td>';
    echo '<td>' . _('No Cards') . '</td>';
    echo '</tr><tr>';
    echo '<td>' . _('Touhou 20 - Fossilized Wonders') . '</td>';
    echo '<td>' . _('No Hyper Breaks') . '</td>';
    echo '</tr></tbody></table>';
    echo '<p>' . _('* Optional') . '</p>';
    echo '<p>' . _('If a run is shown to have been cheated beyond reasonable doubt, for example by using savestates, pause buffering, or slowdown, it will be removed from the website.') . '</p>';
    echo '<h2>' . _('Submission') . '</h2>';
    echo '<p>' . _('At present, we do <strong>not</strong> use a submission form. If you upload your replay or video somewhere, it will eventually be noticed by us and added to the website.') . '</p>';
    echo '<p>' . _('If we missed your run, you can contact <a href="https://bsky.app/profile/maribelhearn42.bsky.social" target="_blank">me</a>, ' .
        '<a href="https://hoangcaominh.github.io/#/profile" target="_blank">Hoàng Cao Minh</a>, <a href="https://www.youtube.com/@valivanvan" target="_blank">crazy4pokemon</a> or ' .
        '<a href="https://www.youtube.com/@allenko1122" target="_blank">AllenKO</a> to add it to the website.') . '</p>';
    echo '</div></div>';
?>
