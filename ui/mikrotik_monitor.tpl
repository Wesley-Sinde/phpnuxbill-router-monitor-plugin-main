{include file="sections/header.tpl"}

<div class="row">
    <div class="col-sm-12">
        <div class="panel panel-hovered mb20 panel-primary">
            <div class="panel-heading">{Lang::T('Directory Download & Backup')}</div>
            <div class="panel-body">
                
                <!-- System Information -->
                <div class="alert alert-info">
                    <h4><i class="fa fa-info-circle"></i> System Information</h4>
                    <div class="row">
                        <div class="col-md-6">
                            <ul class="list-unstyled">
                                <li><strong>PHP Version:</strong> {$systemInfo.php_version}</li>
                                <li><strong>Memory Limit:</strong> {$systemInfo.memory_limit}</li>
                                <li><strong>Max Execution Time:</strong> {$systemInfo.max_execution_time}s</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <ul class="list-unstyled">
                                <li><strong>ZIP Extension:</strong> 
                                    {if $systemInfo.zip_available}
                                        <span class="text-success"><i class="fa fa-check"></i> Available</span>
                                    {else}
                                        <span class="text-danger"><i class="fa fa-times"></i> Not Available</span>
                                    {/if}
                                </li>
                                <li><strong>Shell Exec:</strong> 
                                    {if $systemInfo.shell_exec_available}
                                        <span class="text-success"><i class="fa fa-check"></i> Available</span>
                                    {else}
                                        <span class="text-danger"><i class="fa fa-times"></i> Not Available</span>
                                    {/if}
                                </li>
                                <li><strong>PHAR Extension:</strong> 
                                    {if $systemInfo.phar_available}
                                        <span class="text-success"><i class="fa fa-check"></i> Available</span>
                                    {else}
                                        <span class="text-danger"><i class="fa fa-times"></i> Not Available</span>
                                    {/if}
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Create New Archive -->
                <div class="row mb20">
                    <div class="col-md-8">
                        <form method="POST" action="{$_url}plugin/directory_download_create" class="form-horizontal">
                            <div class="form-group">
                                <label class="col-md-3 control-label">Compression Method:</label>
                                <div class="col-md-9">
                                    <select name="compression_method" class="form-control">
                                        <option value="auto">Auto (Try all available methods)</option>
                                        {if $systemInfo.shell_exec_available}
                                        <option value="shell_tar">Shell TAR (Recommended)</option>
                                        <option value="shell_zip">Shell ZIP</option>
                                        {/if}
                                        {if $systemInfo.zip_available}
                                        <option value="php_zip">PHP ZIP Extension</option>
                                        {/if}
                                        {if $systemInfo.phar_available}
                                        <option value="phar">PHAR Archive</option>
                                        {/if}
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="col-md-3 control-label">Exclude Patterns:</label>
                                <div class="col-md-9">
                                    <textarea name="exclude_patterns" class="form-control" rows="4" placeholder="One pattern per line (e.g., *.log, temp/*, .git/*, node_modules/*)">*.log
*.tmp
.git/*
node_modules/*
temp/*
cache/*
*.cache</textarea>
                                    <small class="help-block">One pattern per line. Wildcards (*) and paths are supported.</small>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="col-md-4">
                        <div class="well">
                            <h4><i class="fa fa-warning text-warning"></i> Important Notes</h4>
                            <ul class="list-unstyled small">
                                <li>• Large directories may take time to compress</li>
                                <li>• Archive will include entire /var/www/html/DEMO directory</li>
                                <li>• Multiple compression methods ensure reliability</li>
                                <li>• Files are temporarily stored in downloads folder</li>
                            </ul>
                            <button type="submit" form="create-archive-form" name="createDownload" class="btn btn-primary btn-block">
                                <i class="fa fa-archive"></i> Create Directory Archive
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Cleanup Old Files -->
                <div class="row mb20">
                    <div class="col-md-12">
                        <div class="panel panel-default">
                            <div class="panel-heading">
                                <h4 class="panel-title">
                                    <a data-toggle="collapse" href="#cleanupPanel">
                                        <i class="fa fa-trash"></i> Cleanup Old Files
                                    </a>
                                </h4>
                            </div>
                            <div id="cleanupPanel" class="panel-collapse collapse">
                                <div class="panel-body">
                                    <form method="POST" action="{$_url}plugin/directory_download_cleanup" class="form-inline">
                                        <div class="form-group">
                                            <label for="days_old">Delete files older than:</label>
                                            <input type="number" name="days_old" id="days_old" value="7" min="1" class="form-control" style="width: 80px;">
                                            <label for="days_old">days</label>
                                        </div>
                                        <button type="submit" name="cleanup" class="btn btn-warning" onclick="return confirm('Are you sure you want to delete old archive files?')">
                                            <i class="fa fa-trash"></i> Cleanup
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Archives List -->
                <div class="table-responsive">
                    {if empty($downloadFiles)}
                        <div class="alert alert-warning text-center">
                            <h4><i class="fa fa-folder-open"></i> No Archives Found</h4>
                            <p>Create your first directory archive using the form above.</p>
                        </div>
                    {else}
                        <table class="table table-bordered table-striped table-condensed">
                            <thead>
                                <tr>
                                    <th><i class="fa fa-file-archive-o"></i> Archive File</th>
                                    <th><i class="fa fa-calendar"></i> Created Date</th>
                                    <th><i class="fa fa-hdd-o"></i> Size</th>
                                    <th><i class="fa fa-cogs"></i> Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {foreach $downloadFiles as $download}
                                <tr>
                                    <td>
                                        <i class="fa fa-file-archive-o text-primary"></i>
                                        <strong>{$download.file}</strong>
                                        <br>
                                        <small class="text-muted">
                                            {if strpos($download.file, '.tar.gz') !== false}
                                                <span class="label label-success">TAR.GZ</span>
                                            {elseif strpos($download.file, '.zip') !== false}
                                                <span class="label label-info">ZIP</span>
                                            {elseif strpos($download.file, '.phar') !== false}
                                                <span class="label label-warning">PHAR</span>
                                            {else}
                                                <span class="label label-default">ARCHIVE</span>
                                            {/if}
                                        </small>
                                    </td>
                                    <td>
                                        <i class="fa fa-clock-o"></i> {$download.creation_date}
                                    </td>
                                    <td>
                                        <span class="badge badge-info">{$download.size}</span>
                                    </td>
                                    <td align="center">
                                        <div class="btn-group" role="group">
                                            <a href="{$_url}plugin/directory_download_file?file={$download.file}" 
                                               class="btn btn-success btn-xs" 
                                               title="Download Archive">
                                                <i class="fa fa-download"></i> Download
                                            </a>
                                            <a href="{$_url}plugin/directory_download_delete?file={$download.file}" 
                                               class="btn btn-danger btn-xs" 
                                               onclick="return confirm('Are you sure you want to delete this archive?')" 
                                               title="Delete Archive">
                                                <i class="fa fa-trash"></i> Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                {/foreach}
                            </tbody>
                        </table>
                    {/if}
                </div>

                <!-- Progress Indicator (Hidden by default) -->
                <div id="progressContainer" class="alert alert-info" style="display: none;">
                    <h4><i class="fa fa-spinner fa-spin"></i> Creating Archive...</h4>
                    <p>This may take several minutes depending on directory size. Please do not close this page.</p>
                    <div class="progress">
                        <div class="progress-bar progress-bar-striped active" style="width: 100%"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Fix form ID -->
<script type="text/javascript">
document.addEventListener('DOMContentLoaded', function() {
    // Add form ID to the create archive form
    var form = document.querySelector('form[action*="directory_download_create"]');
    if (form) {
        form.id = 'create-archive-form';
        
        // Show progress indicator when form is submitted
        form.addEventListener('submit', function() {
            document.getElementById('progressContainer').style.display = 'block';
            document.querySelector('button[name="createDownload"]').disabled = true;
        });
    }
    
    // Auto-hide alerts after 5 seconds
    var alerts = document.querySelectorAll('.alert-success, .alert-danger');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            alert.style.opacity = '0';
            setTimeout(function() {
                alert.style.display = 'none';
            }, 300);
        }, 5000);
    });
});
</script>

<style>
.badge-info {
    background-color: #5bc0de;
}
.panel-title a {
    text-decoration: none;
}
.panel-title a:hover {
    text-decoration: none;
}
.help-block {
    font-size: 11px;
    color: #737373;
}
.btn-group .btn {
    margin: 0 1px;
}
.well h4 {
    margin-top: 0;
}
.table tbody tr:hover {
    background-color: #f5f5f5;
}
.progress {
    margin-bottom: 0;
}
</style>

<div class="row mt20">
    <div class="col-sm-12">
        <div class="panel panel-default">
            <div class="panel-heading">
                <h4><i class="fa fa-question-circle"></i> Usage Instructions</h4>
            </div>
            <div class="panel-body">
                <div class="row">
                    <div class="col-md-6">
                        <h5><strong>Compression Methods:</strong></h5>
                        <ul>
                            <li><strong>Auto:</strong> Tries all available methods until one succeeds</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <h5><strong>Important Notes:</strong></h5>
                        <ul>
                            <li>Archives are created from <code>/var/www/html/DEMO</code> directory</li>
                        </ul>
                    </div>
                </div>
                
                <div class="alert alert-warning mt15">
                    <strong><i class="fa fa-exclamation-triangle"></i> Server Requirements:</strong>
                    <p class="mb0">This plugin requires at least one of the following: PHP ZIP extension, Shell access (tar/zip commands), or PHAR extension. The plugin will automatically detect and use the best available method.</p>
                </div>
            </div>
        </div>
    </div>
</div>

{include file="sections/footer.tpl"}