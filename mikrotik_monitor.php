<?php
register_menu("Directory Download", true, "directory_download_list", 'SETTINGS', '');

if (!in_array($admin['user_type'], ['SuperAdmin'])) {
    _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
}

if ($_SERVER['REQUEST_URI'] === '/plugin/directory_download_list') {
    directory_download_list();
} elseif ($_SERVER['REQUEST_URI'] === '/plugin/directory_download_create') {
    directory_download_create();
} elseif ($_SERVER['REQUEST_URI'] === '/plugin/directory_download_file') {
    directory_download_file();
} elseif ($_SERVER['REQUEST_URI'] === '/plugin/directory_download_delete') {
    directory_download_delete();
} elseif ($_SERVER['REQUEST_URI'] === '/plugin/directory_download_cleanup') {
    directory_download_cleanup();
}

function directory_download_list()
{
    global $ui;
    _admin();
    if (!in_array($admin['user_type'], ['SuperAdmin'])) {
        _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
    }

    $ui->assign('_title', 'Directory Download');
    $ui->assign('_system_menu', 'settings');
    $admin = Admin::_info();
    $ui->assign('_admin', $admin);

    $downloadDir = File::pathFixer("system/cache");
    
    // The cache directory should already exist, but check anyway
    if (!file_exists($downloadDir)) {
        mkdir($downloadDir, 0755, true);
    }

    // Get a list of download files in the cache directory (only archive files)
    $downloadFiles = scandir($downloadDir);
    $downloadFiles = array_diff($downloadFiles, array('..', '.')); // Exclude parent and current directory entries
    
    // Filter only archive files
    $archiveFiles = array_filter($downloadFiles, function($file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        return in_array($ext, ['zip', 'gz', 'tar', 'phar']) || 
               (strpos($file, 'directory_backup_') === 0 || strpos($file, 'auto_backup_') === 0);
    });

    // Sort the archive files by modification time, in descending order
    usort($archiveFiles, function ($a, $b) use ($downloadDir) {
        return filemtime($downloadDir . '/' . $b) - filemtime($downloadDir . '/' . $a);
    });

    // Calculate the size and creation date of each archive file
    $downloadFilesWithInfo = [];
    foreach ($archiveFiles as $file) {
        $filePath = $downloadDir . '/' . $file;
        $size = getFileSize($filePath);
        $creationDate = date('Y-m-d H:i:s', filemtime($filePath));
        $downloadFilesWithInfo[] = [
            'file' => $file,
            'size' => $size,
            'creation_date' => $creationDate
        ];
    }

    // Get system info
    $systemInfo = getSystemInfo();
    
    // Assign variables for Smarty
    $ui->assign('downloadFiles', $downloadFilesWithInfo);
    $ui->assign('systemInfo', $systemInfo);

    // Display the template
    $ui->display('directory_download.tpl');
}

function getFileSize($filePath)
{
    $size = filesize($filePath);

    if ($size === false) {
        return 'Unable to determine file size.';
    }

    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $index = 0;

    while ($size >= 1024 && $index < count($units) - 1) {
        $size /= 1024;
        $index++;
    }

    return round($size, 2) . ' ' . $units[$index];
}

function getSystemInfo()
{
    $info = [];
    $info['zip_available'] = extension_loaded('zip');
    $info['shell_exec_available'] = function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', ini_get('disable_functions'))));
    $info['phar_available'] = extension_loaded('phar') && !ini_get('phar.readonly');
    $info['php_version'] = PHP_VERSION;
    $info['memory_limit'] = ini_get('memory_limit');
    $info['max_execution_time'] = ini_get('max_execution_time');
    
    return $info;
}

function directory_download_create()
{
    _admin();
    if (!in_array($admin['user_type'], ['SuperAdmin'])) {
        _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
    }

    if (isset($_POST['createDownload'])) {
        $method = $_POST['compression_method'] ?? 'auto';
        $excludePatterns = explode("\n", str_replace("\r", "", $_POST['exclude_patterns'] ?? ''));
        $excludePatterns = array_filter(array_map('trim', $excludePatterns));
        
        // Set longer execution time for large directories
        set_time_limit(0);
        ini_set('memory_limit', '1G');
        
        $result = createDirectoryArchive($method, $excludePatterns);
        
        if ($result['success']) {
            r2(U . 'plugin/directory_download_list', 's', $result['message']);
        } else {
            r2(U . 'plugin/directory_download_list', 'e', $result['message']);
        }
    }
}

function createDirectoryArchive($preferredMethod = 'auto', $excludePatterns = [])
{
    $sourceDir = '/var/www/html/DEMO';
    $downloadDir = File::pathFixer("system/cache");
    $timestamp = date('Y-m-d_H-i-s');
    $archiveName = "directory_backup_{$timestamp}";
    
    // Ensure cache directory exists
    if (!file_exists($downloadDir)) {
        mkdir($downloadDir, 0755, true);
    }

    $methods = [];
    
    // Determine available methods
    if ($preferredMethod === 'auto') {
        if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', ini_get('disable_functions'))))) {
            $methods[] = 'shell_tar';
            $methods[] = 'shell_zip';
        }
        if (extension_loaded('zip')) {
            $methods[] = 'php_zip';
        }
        if (extension_loaded('phar') && !ini_get('phar.readonly')) {
            $methods[] = 'phar';
        }
    } else {
        $methods[] = $preferredMethod;
    }

    $lastError = '';
    
    // Try each method until one succeeds
    foreach ($methods as $method) {
        try {
            $result = executeCompressionMethod($method, $sourceDir, $downloadDir, $archiveName, $excludePatterns);
            if ($result['success']) {
                return $result;
            }
            $lastError = $result['message'];
        } catch (Exception $e) {
            $lastError = $e->getMessage();
            continue;
        }
    }
    
    return [
        'success' => false,
        'message' => "All compression methods failed. Last error: " . $lastError
    ];
}

function executeCompressionMethod($method, $sourceDir, $downloadDir, $archiveName, $excludePatterns)
{
    switch ($method) {
        case 'shell_tar':
            return createArchiveShellTar($sourceDir, $downloadDir, $archiveName, $excludePatterns);
        case 'shell_zip':
            return createArchiveShellZip($sourceDir, $downloadDir, $archiveName, $excludePatterns);
        case 'php_zip':
            return createArchivePhpZip($sourceDir, $downloadDir, $archiveName, $excludePatterns);
        case 'phar':
            return createArchivePhar($sourceDir, $downloadDir, $archiveName, $excludePatterns);
        default:
            return ['success' => false, 'message' => "Unknown compression method: {$method}"];
    }
}

function createArchiveShellTar($sourceDir, $downloadDir, $archiveName, $excludePatterns)
{
    $archivePath = $downloadDir . '/' . $archiveName . '.tar.gz';
    
    // Build exclude parameters
    $excludeParams = '';
    foreach ($excludePatterns as $pattern) {
        $excludeParams .= " --exclude='{$pattern}'";
    }
    
    // Default exclusions - include the cache directory to avoid recursive backup
    $excludeParams .= " --exclude='*.log' --exclude='*.tmp' --exclude='.git' --exclude='node_modules' --exclude='system/cache/*'";
    
    $command = "cd " . dirname($sourceDir) . " && tar -czf '{$archivePath}' {$excludeParams} '" . basename($sourceDir) . "' 2>&1";
    $output = @shell_exec($command);
    
    if (file_exists($archivePath) && filesize($archivePath) > 0) {
        return [
            'success' => true,
            'message' => "Directory archive created successfully using TAR method. Size: " . getFileSize($archivePath),
            'file' => basename($archivePath),
            'method' => 'shell_tar'
        ];
    }
    
    return [
        'success' => false,
        'message' => "TAR compression failed. Output: " . $output
    ];
}

function createArchiveShellZip($sourceDir, $downloadDir, $archiveName, $excludePatterns)
{
    $archivePath = $downloadDir . '/' . $archiveName . '.zip';
    
    // Build exclude parameters for zip
    $excludeParams = '';
    foreach ($excludePatterns as $pattern) {
        $excludeParams .= " -x '{$pattern}'";
    }
    
    // Add common excludes - include cache directory to avoid recursive backup
    $excludeParams .= " -x '*.log' '*.tmp' '.git/*' 'node_modules/*' 'system/cache/*'";
    
    $command = "cd " . dirname($sourceDir) . " && zip -r '{$archivePath}' '" . basename($sourceDir) . "' {$excludeParams} 2>&1";
    $output = @shell_exec($command);
    
    if (file_exists($archivePath) && filesize($archivePath) > 0) {
        return [
            'success' => true,
            'message' => "Directory archive created successfully using ZIP method. Size: " . getFileSize($archivePath),
            'file' => basename($archivePath),
            'method' => 'shell_zip'
        ];
    }
    
    return [
        'success' => false,
        'message' => "ZIP compression failed. Output: " . $output
    ];
}

function createArchivePhpZip($sourceDir, $downloadDir, $archiveName, $excludePatterns)
{
    if (!extension_loaded('zip')) {
        return ['success' => false, 'message' => 'ZIP extension not available'];
    }
    
    $archivePath = $downloadDir . '/' . $archiveName . '.zip';
    $zip = new ZipArchive();
    
    if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
        return ['success' => false, 'message' => 'Cannot create ZIP file'];
    }
    
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    
    $fileCount = 0;
    foreach ($iterator as $file) {
        $filePath = $file->getRealPath();
        $relativePath = str_replace($sourceDir . DIRECTORY_SEPARATOR, '', $filePath);
        
        // Check if file should be excluded
        if (shouldExcludeFile($relativePath, $excludePatterns)) {
            continue;
        }
        
        if ($file->isDir()) {
            $zip->addEmptyDir($relativePath);
        } elseif ($file->isFile()) {
            $zip->addFile($filePath, $relativePath);
            $fileCount++;
            
            // Prevent memory issues by processing in batches
            if ($fileCount % 1000 === 0) {
                $zip->close();
                $zip->open($archivePath, ZipArchive::CREATE);
            }
        }
    }
    
    $result = $zip->close();
    
    if ($result && file_exists($archivePath) && filesize($archivePath) > 0) {
        return [
            'success' => true,
            'message' => "Directory archive created successfully using PHP ZIP method. Files: {$fileCount}, Size: " . getFileSize($archivePath),
            'file' => basename($archivePath),
            'method' => 'php_zip'
        ];
    }
    
    return [
        'success' => false,
        'message' => 'PHP ZIP compression failed'
    ];
}

function createArchivePhar($sourceDir, $downloadDir, $archiveName, $excludePatterns)
{
    if (!extension_loaded('phar') || ini_get('phar.readonly')) {
        return ['success' => false, 'message' => 'PHAR extension not available or readonly'];
    }
    
    $archivePath = $downloadDir . '/' . $archiveName . '.phar';
    
    try {
        $phar = new PharData($archivePath);
        $phar->buildFromDirectory($sourceDir);
        $phar->compress(Phar::GZ);
        
        // Remove uncompressed version
        @unlink($archivePath);
        $archivePath .= '.gz';
        
        if (file_exists($archivePath) && filesize($archivePath) > 0) {
            return [
                'success' => true,
                'message' => "Directory archive created successfully using PHAR method. Size: " . getFileSize($archivePath),
                'file' => basename($archivePath),
                'method' => 'phar'
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'PHAR compression failed: ' . $e->getMessage()
        ];
    }
    
    return [
        'success' => false,
        'message' => 'PHAR compression failed'
    ];
}

function shouldExcludeFile($relativePath, $excludePatterns)
{
    // Default exclusions - prevent recursive backup of cache directory
    $defaultExcludes = ['*.log', '*.tmp', '.git', 'node_modules', '*.cache', 'system/cache'];
    $allPatterns = array_merge($excludePatterns, $defaultExcludes);
    
    foreach ($allPatterns as $pattern) {
        if (fnmatch($pattern, $relativePath) || strpos($relativePath, $pattern) !== false) {
            return true;
        }
    }
    
    return false;
}

function directory_download_file()
{
    _admin();
    if (!in_array($admin['user_type'], ['SuperAdmin'])) {
        _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
    }
    
    if (!empty($_GET['file'])) {
        $fileName = basename($_GET['file']);
        $filePath = File::pathFixer("system/cache") . '/' . $fileName;
        
        if (!empty($fileName) && file_exists($filePath)) {
            // Determine content type based on file extension
            $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            $contentType = 'application/octet-stream';
            
            switch ($fileExt) {
                case 'zip':
                    $contentType = 'application/zip';
                    break;
                case 'gz':
                case 'tar':
                    $contentType = 'application/gzip';
                    break;
                case 'phar':
                    $contentType = 'application/phar';
                    break;
            }
            
            // Clean output buffer
            if (ob_get_level()) {
                ob_end_clean();
            }
            
            // Set headers for download
            header("Cache-Control: public");
            header("Content-Description: File Transfer");
            header("Content-Disposition: attachment; filename=\"{$fileName}\"");
            header("Content-Type: {$contentType}");
            header("Content-Transfer-Encoding: binary");
            header("Content-Length: " . filesize($filePath));
            
            // Read and output file in chunks to handle large files
            $handle = fopen($filePath, 'rb');
            while (!feof($handle)) {
                echo fread($handle, 8192);
                flush();
            }
            fclose($handle);
            exit;
        } else {
            r2(U . 'plugin/directory_download_list', 'e', Lang::T("The file does not exist."));
        }
    }
}

function directory_download_delete()
{
    _admin();
    if (!in_array($admin['user_type'], ['SuperAdmin'])) {
        _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
    }
    
    if (!empty($_GET['file'])) {
        $fileName = basename($_GET['file']);
        $downloadDir = File::pathFixer("system/cache");
        $filePath = $downloadDir . '/' . $fileName;
        
        if (file_exists($filePath) && strpos(realpath($filePath), realpath($downloadDir)) === 0) {
            unlink($filePath);
            r2(U . 'plugin/directory_download_list', 's', Lang::T("Download file deleted successfully."));
        } else {
            r2(U . 'plugin/directory_download_list', 'e', Lang::T("Error deleting download file."));
        }
    }
}

function directory_download_cleanup()
{
    _admin();
    if (!in_array($admin['user_type'], ['SuperAdmin'])) {
        _alert(Lang::T('You do not have permission to access this page'), 'danger', "dashboard");
    }
    
    if (isset($_POST['cleanup'])) {
        $downloadDir = File::pathFixer("system/cache");
        $daysOld = intval($_POST['days_old'] ?? 7);
        $cutoffTime = time() - ($daysOld * 24 * 60 * 60);
        
        $deletedCount = 0;
        $files = scandir($downloadDir);
        
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') continue;
            
            $filePath = $downloadDir . '/' . $file;
            // Only delete archive files that we created
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $isArchive = in_array($ext, ['zip', 'gz', 'tar', 'phar']) || 
                        (strpos($file, 'directory_backup_') === 0 || strpos($file, 'auto_backup_') === 0);
            
            if (is_file($filePath) && $isArchive && filemtime($filePath) < $cutoffTime) {
                unlink($filePath);
                $deletedCount++;
            }
        }
        
        r2(U . 'plugin/directory_download_list', 's', "Cleaned up {$deletedCount} old files.");
    }
}