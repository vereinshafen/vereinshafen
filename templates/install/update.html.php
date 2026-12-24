<?php
/**
 * The update page: the notice with the administrator's login, or the progress of the update. Variables: $texts, $stylesheet, $error,
 * $progress, and with a progress also $position and $failed.
 *
 * @var array<string, string>                    $texts
 * @var string|null                              $stylesheet
 * @var string|null                              $error
 * @var bool                                     $codeStep
 * @var bool                                     $recovery
 * @var string|null                              $keyOptions the request options of the administrator's key, null without a key
 * @var string|null                              $nonce
 * @var bool                                     $showCode
 * @var Vereinshafen\Core\Step\StepProgress|null $progress
 * @var string                                   $position
 * @var bool                                     $failed
 */
$e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($progress !== null && !$failed) { ?>
    <meta http-equiv="refresh" content="1">
<?php } ?>
    <title><?php echo $e($texts['update_title']); ?></title>
<?php if ($stylesheet !== null) { ?>
    <link rel="stylesheet" href="<?php echo $e($stylesheet); ?>">
<?php } ?>
</head>
<body class="d-flex flex-column">
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="card card-md">
            <div class="card-body">
                <h1 class="h2 text-center mb-4"><?php echo $e($texts['update_title']); ?></h1>
<?php if ($progress === null) { ?>
                <p><?php echo $e($codeStep ? $texts['update_code_notice'] : $texts['update_notice']); ?></p>
<?php if ($error !== null) { ?>
                <div class="alert alert-danger" role="alert"><?php echo $e($texts[$error]); ?></div>
<?php } ?>
<?php if ($codeStep) { ?>
<?php if ($keyOptions !== null) { ?>
                <form method="post" class="mb-3">
                    <input type="hidden" name="credential" value="">
                    <div id="update-key-error" class="alert alert-danger d-none" role="alert"><?php echo $e($texts['update_key_cancelled']); ?></div>
                    <button type="button" id="update-key" class="btn btn-primary w-100 d-none" data-options="<?php echo $e($keyOptions); ?>"><?php echo $e($texts['update_key_use']); ?></button>
                </form>
                <script nonce="<?php echo $e((string) $nonce); ?>">
                    (function () {
                        var button = document.getElementById('update-key');
                        var credential = window.PublicKeyCredential;
                        if (!window.isSecureContext || !credential || !credential.prototype || typeof credential.prototype.toJSON !== 'function' || typeof credential.parseRequestOptionsFromJSON !== 'function' || !navigator.credentials) {
                            return;
                        }
                        button.classList.remove('d-none');
                        button.addEventListener('click', function () {
                            document.getElementById('update-key-error').classList.add('d-none');
                            navigator.credentials.get({ publicKey: credential.parseRequestOptionsFromJSON(JSON.parse(button.dataset.options)) }).then(function (answer) {
                                if (!answer) {
                                    throw new Error('empty');
                                }
                                button.form.elements.credential.value = JSON.stringify(answer.toJSON());
                                button.form.submit();
                            }).catch(function () {
                                document.getElementById('update-key-error').classList.remove('d-none');
                            });
                        });
                    }());
                </script>
<?php } ?>
<?php if ($showCode) { ?>
                <form method="post">
                    <div class="mb-3">
                        <label class="form-label" for="update-code"><?php echo $e($recovery ? $texts['update_recovery_label'] : $texts['update_code']); ?></label>
                        <input class="form-control" type="text" id="update-code" name="code" autocomplete="one-time-code" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><?php echo $e($texts['update_submit']); ?></button>
                </form>
<?php } ?>
<?php if (!$recovery) { ?>
                <p class="mt-3 mb-0"><a href="?recovery=1"><?php echo $e($texts['update_use_recovery']); ?></a></p>
<?php } ?>
<?php } else { ?>
                <form method="post">
                    <div class="mb-3">
                        <label class="form-label" for="update-login"><?php echo $e($texts['update_login']); ?></label>
                        <input class="form-control" type="text" id="update-login" name="login" autocomplete="username" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="update-password"><?php echo $e($texts['password']); ?></label>
                        <input class="form-control" type="password" id="update-password" name="password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><?php echo $e($texts['update_submit']); ?></button>
                </form>
<?php } ?>
<?php } else { ?>
                <div class="progress mb-3">
                    <div class="progress-bar" style="width: <?php echo $progress->total > 0 ? (int) round(100 * $progress->done / $progress->total) : 0; ?>%"></div>
                </div>
                <p><?php echo $e($position); ?></p>
<?php if ($progress->step !== null) { ?>
                <p class="text-secondary"><?php echo $e(strtr($texts['schema_name'], ['%step%' => $progress->step])); ?></p>
<?php } ?>
<?php if ($failed) { ?>
                <div class="alert alert-danger" role="alert"><?php echo $e(strtr($texts['schema_failed'], ['%error%' => (string) $progress->error])); ?></div>
                <a class="btn btn-primary" href=""><?php echo $e($texts['schema_retry']); ?></a>
<?php } ?>
<?php } ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
