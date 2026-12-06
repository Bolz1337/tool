<?php
$minute = 15;
$limit = (60 * $minute);
ini_set('memory_limit', '-1');
ini_set('max_execution_time', $limit);
set_time_limit($limit);

/**
 * Recursive listing files
 */
function recursiveScan($directory, &$entries_array = array())
{
    $handle = @opendir($directory);
    if ($handle) {
        while (($entry = readdir($handle)) !== false) {
            if ($entry == '.' || $entry == '..') continue;
            $entry = $directory . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($entry) && is_readable($directory) && !is_link($directory)) {
                $entries_array = recursiveScan($entry, $entries_array);
            } elseif (is_file($entry) && is_readable($entry)) {
                $entries_array['file_writable'][] = $entry;
            } else {
                $entries_array['file_not_writable'][] = $entry;
            }
        }
        closedir($handle);
    }
    return $entries_array;
}

/**
 * Sort array of files by latest modified time
 */
function sortByLastModified($files)
{
    if (empty($files)) return $files;
    @array_multisort(array_map('filemtime', $files), SORT_DESC, $files);
    return $files;
}

/**
 * Recursively list files by descending modified time
 */
function getSortedByTime($path)
{
    $result = recursiveScan($path);
    $fileWritable = isset($result['file_writable']) ? $result['file_writable'] : array();
    $fileNotWritable = isset($result['file_not_writable']) ? $result['file_not_writable'] : array();
    $fileWritable = sortByLastModified($fileWritable);

    return array(
        'file_writable' => $fileWritable,
        'file_not_writable' => $fileNotWritable
    );
}

/**
 * Recursively list files by extension
 */
function getSortedByExtension($path, $ext)
{
    $result = getSortedByTime($path);
    $fileWritable = $result['file_writable'];
    $fileNotWritable = $result['file_not_writable'];

    $sortedWritableFile = array();
    $sortedNotWritableFile = array();

    foreach ($fileWritable as $entry) {
        $pathinfo = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
        if (in_array($pathinfo, $ext)) {
            $sortedWritableFile[] = $entry;
        }
    }
    
    if (!empty($fileNotWritable)) {
        foreach ($fileNotWritable as $entry) {
            $pathinfo = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (in_array($pathinfo, $ext)) {
                $sortedNotWritableFile[] = $entry;
            }
        }
    }
    
    return array(
        'file_writable' => $sortedWritableFile,
        'file_not_writable' => !empty($sortedNotWritableFile) ? $sortedNotWritableFile : false
    );
}

/**
 * Get lowercase array of tokens in a file
 */
function getFileTokens($filename)
{
    $fileContent = @file_get_contents($filename);
    if ($fileContent === false) return array();
    
    $fileContent = preg_replace('/<\?([^p=\w])/m', '<?php ', $fileContent);
    $token = @token_get_all($fileContent);
    if (!is_array($token)) return array();
    
    $output = array();
    $tokenCount = count($token);

    if ($tokenCount > 0) {
        for ($i = 0; $i < $tokenCount; $i++) {
            if (is_array($token[$i]) && isset($token[$i][1])) {
                $output[] = strtolower($token[$i][1]);
            }
        }
    }
    $output = array_values(
        array_unique(array_filter(array_map("trim", $output)))
    );
    return $output;
}

/**
 * Compare tokens and return matched tokens
 */
function compareTokens($tokenNeedles, $tokenHaystack)
{
    $output = array();
    foreach ($tokenNeedles as $tokenNeedle) {
        if (in_array($tokenNeedle, $tokenHaystack)) {
            $output[] = $tokenNeedle;
        }
    }
    return $output;
}

/**
 * Check if file was modified within time threshold
 */
function isFileRecentlyModified($filepath, $threshold, $unit) {
    $fileTime = @filemtime($filepath);
    if (!$fileTime) return false;
    
    $multipliers = array('minutes' => 60, 'hours' => 3600, 'days' => 86400);
    $thresholdSeconds = $threshold * (isset($multipliers[$unit]) ? $multipliers[$unit] : 60);
    return (time() - $fileTime) <= $thresholdSeconds;
}

/**
 * Format time ago string
 */
function getFileTimeAgo($filepath) {
    $fileTime = @filemtime($filepath);
    if (!$fileTime) return 'Unknown';
    
    $diff = time() - $fileTime;
    if ($diff < 60) return $diff . ' seconds ago';
    if ($diff < 3600) return floor($diff / 60) . ' minutes ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    return floor($diff / 86400) . ' days ago';
}

/**
 * Format file size
 */
function getFileSizeFormatted($filepath) {
    $size = @filesize($filepath);
    if ($size === false) return 'Unknown';
    
    $units = array('B', 'KB', 'MB', 'GB');
    $i = 0;
    while ($size >= 1024 && $i < count($units) - 1) {
        $size /= 1024;
        $i++;
    }
    return round($size, 2) . ' ' . $units[$i];
}

$ext = array(
    'php', 'phps', 'pht', 'phpt', 'phtml', 'phar',
    'php3', 'php4', 'php5', 'php7', 'php8', 'suspected'
);

$tokenNeedles = array(
    'base64_decode', 'rawurldecode', 'urldecode', 'gzinflate', 'gzuncompress',
    'str_rot13', 'convert_uu', 'htmlspecialchars_decode', 'bin2hex', 'hex2bin',
    'hexdec', 'chr', 'strrev', 'goto', 'implode', 'strtr', 'extract',
    'parse_str', 'substr', 'mb_substr', 'str_replace', 'substr_replace',
    'preg_replace', 'exif_read_data', 'readgzfile',
    'eval', 'exec', 'shell_exec', 'system', 'passthru', 'pcntl_fork',
    'fsockopen', 'proc_open', 'popen', 'assert', 'posix_kill', 'posix_setpgid',
    'posix_setsid', 'posix_setuid', 'proc_nice', 'proc_close', 'proc_terminate',
    'apache_child_terminate',
    'posix_getuid', 'posix_geteuid', 'posix_getegid', 'posix_getpwuid',
    'posix_getgrgid', 'posix_mkfifo', 'posix_getlogin', 'posix_ttyname',
    'getenv', 'proc_get_status', 'get_cfg_var', 'disk_free_space',
    'disk_total_space', 'diskfreespace', 'getlastmo', 'getmyinode',
    'getmypid', 'getmyuid', 'getmygid', 'fileowner', 'filegroup',
    'get_current_user', 'pathinfo', 'getcwd', 'sys_get_temp_dir',
    'basename', 'phpinfo',
    'mysql_connect', 'mysqli_connect', 'mysqli_query', 'mysql_query',
    'fopen', 'fsockopen', 'file_put_contents', 'file_get_contents',
    'url_get_contents', 'stream_get_meta_data', 'move_uploaded_file',
    '$_files', 'copy', 'include', 'include_once', 'require', 'require_once',
    '__file__', 'mail', 'putenv', 'curl_init', 'tmpfile', 'allow_url_fopen', 
    'ini_set', 'set_time_limit', 'session_start', 'symlink', '__halt_compiler',
    '__compiler_halt_offset__', 'error_reporting', 'create_function',
    'get_magic_quotes_gpc', '$auth_pass', '$password', 'slot',
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Golek Perkoro</title>
    <style type="text/css">
        @import url('https://fonts.googleapis.com/css?family=Ubuntu+Mono&display=swap');
        body {
            font-family: 'Ubuntu Mono', monospace;
            color: #8a8a8a;
            background: #0d0d0d;
            margin: 0;
            padding: 20px;
        }
        table {
            border-spacing: 0;
            padding: 10px;
            border-radius: 4px;
            border: 1px solid #333;
            background: #111;
        }
        tr, td {
            padding: 6px 8px;
        }
        th {
            color: #e0e0e0;
            padding: 8px;
            font-size: 18px;
            text-align: center;
            border-bottom: 1px solid #333;
        }
        input, select {
            font-family: 'Ubuntu Mono', monospace;
            border: 1px solid #333;
            outline: none;
            padding: 6px;
            color: #aaa;
            background: #1a1a1a;
            border-radius: 3px;
            box-sizing: border-box;
        }
        input[type=text], input[type=number] { width: 100%; }
        input[type=submit] {
            color: #aaa;
            border: 1px solid #333;
            background: #1a1a1a;
            padding: 8px;
            width: 100%;
            cursor: pointer;
            font-weight: bold;
        }
        input[type=submit]:hover, input[type=submit]:focus {
            background: #222;
            border-color: #e94560;
            color: #e94560;
        }
        input[type=text]:hover, input[type=number]:hover, select:hover {
            border-color: #e94560;
        }
        input[type=checkbox] { margin-right: 5px; }
        label { font-size: 12px; color: #777; }
        tr:hover { background: #161616; }
        td small {
            display: block;
            margin-top: 2px;
            color: #555;
            font-size: 11px;
        }
        .badge-new {
            background: #e94560;
            color: #fff;
            padding: 1px 5px;
            border-radius: 2px;
            font-size: 10px;
            margin-left: 4px;
            font-weight: bold;
        }
        .stats {
            text-align: center;
            padding: 8px;
            color: #555;
            font-size: 11px;
            border: 1px solid #333;
            border-radius: 4px;
            margin-top: 10px;
            background: #111;
        }
        .copy-btn {
            background: #1a1a1a;
            border: 1px solid #333;
            color: #777;
            padding: 4px 8px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 11px;
            margin-left: 10px;
        }
        .copy-btn:hover { border-color: #e94560; color: #e94560; }
        .suspicious-recent { color: #ff5555; font-weight: bold; }
        .suspicious-old { color: #cc3333; font-weight: bold; }
        .clean-recent { color: #888; }
        .recent-border { border-left: 3px solid #e94560; }
    </style>
</head>
<body>
    <script type="text/javascript">
        function copytable(el) {
            var elTable = document.getElementById(el);
            var range = document.createRange();
            range.selectNodeContents(elTable);
            window.getSelection().removeAllRanges();
            window.getSelection().addRange(range);
            document.execCommand('copy');
            window.getSelection().removeAllRanges();
        }
    </script>
    
    <form method="post" style="max-width: 600px; margin: 0 auto;">
        <table width="100%">
            <tr><th>Golek Perkoro</th></tr>
            <tr>
                <td>
                    <label>Scan Directory:</label><br>
                    <input type="text" name="dir" value="<?= htmlspecialchars(getcwd()) ?>">
                </td>
            </tr>
            <tr>
                <td>
                    <label>Time Threshold:</label><br>
                    <input type="number" name="time_threshold" value="60" min="1" style="width:45%;display:inline-block;">
                    <select name="time_unit" style="width:50%;display:inline-block;">
                        <option value="minutes">Minutes</option>
                        <option value="hours">Hours</option>
                        <option value="days">Days</option>
                    </select>
                </td>
            </tr>
            <tr>
                <td>
                    <label><input type="checkbox" name="show_recent_only" value="1"> Show only recently modified files</label>
                    <label style="float:right;"><input type="checkbox" name="show_all_recent" value="1" checked> Show recent clean files</label>
                </td>
            </tr>
            <tr><td><input type="submit" name="submit" value="Gas Golek!"></td></tr>

            <?php if (isset($_POST['submit'])) { 
                $path = isset($_POST['dir']) ? $_POST['dir'] : getcwd();
                $timeThreshold = isset($_POST['time_threshold']) ? (int)$_POST['time_threshold'] : 60;
                $timeUnit = isset($_POST['time_unit']) ? $_POST['time_unit'] : 'minutes';
                $showRecentOnly = isset($_POST['show_recent_only']) && $_POST['show_recent_only'] == '1';
                $showAllRecent = isset($_POST['show_all_recent']) && $_POST['show_all_recent'] == '1';
                
                $result = getSortedByExtension($path, $ext);
                $fileWritable = sortByLastModified($result['file_writable']);
                
                $totalScanned = 0;
                $totalSuspicious = 0;
                $totalRecent = 0;
            ?>
                <tr>
                    <td>
                        <span style="font-weight:bold;font-size:18px;">HASILE</span>
                        <input type="button" class="copy-btn" value="Copy Results" onClick="copytable('result')">
                    </td>
                </tr>
            </table>
            
            <div class="stats">Threshold: <?= $timeThreshold ?> <?= ucfirst($timeUnit) ?> | Scan started: <?= date('H:i:s') ?></div>
            
            <table id="result" width="100%">
                <?php
                foreach ($fileWritable as $file) {
                    $filePath = str_replace('\\', '/', $file);
                    $totalScanned++;
                    
                    $isRecent = isFileRecentlyModified($filePath, $timeThreshold, $timeUnit);
                    if ($isRecent) $totalRecent++;
                    
                    if ($showRecentOnly && !$isRecent) continue;
                    
                    $tokens = getFileTokens($filePath);
                    $cmp = compareTokens($tokenNeedles, $tokens);
                    $matchedTokens = implode(', ', $cmp);
                    
                    $timeAgo = getFileTimeAgo($filePath);
                    $fileSize = getFileSizeFormatted($filePath);
                    $recentBadge = $isRecent ? '<span class="badge-new">[NEW]</span>' : '';
                    $borderClass = $isRecent ? 'recent-border' : '';
                    
                    if (!empty($matchedTokens)) {
                        $totalSuspicious++;
                        $colorClass = $isRecent ? 'suspicious-recent' : 'suspicious-old';
                        echo '<tr class="'. $borderClass .'"><td><span class="'. $colorClass .'">'. htmlspecialchars($filePath) .'</span>'. $recentBadge .'<br><small>Modified: '. $timeAgo .' | Size: '. $fileSize .' | Tokens: '. htmlspecialchars($matchedTokens) .'</small></td></tr>';
                    } elseif ($showAllRecent && $isRecent) {
                        echo '<tr class="'. $borderClass .'"><td><span class="clean-recent">'. htmlspecialchars($filePath) .'</span>'. $recentBadge .'<br><small>Modified: '. $timeAgo .' | Size: '. $fileSize .' | Status: Clean (recent)</small></td></tr>';
                    }
                }
                
                if ($totalScanned > 0) {
                    echo '</table><div class="stats">Scanned: '. $totalScanned .' | Suspicious: '. $totalSuspicious .' | Recent: '. $totalRecent .'</div>';
                } else {
                    echo '<tr><td style="text-align:center;color:#555;">No files found matching criteria.</td></tr>';
                }
            } ?>
            </table>
        </form>
    </body>
</html>