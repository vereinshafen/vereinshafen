<?php
/**
 * The progress page of the schema run. Variables: $texts, $progress, $position, $failed, $stylesheet.
 *
 * @var array<string, string>               $texts
 * @var Vereinshafen\Core\Step\StepProgress $progress
 * @var string                              $position
 * @var bool                                $failed
 * @var string|null                         $stylesheet
 */
$e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (!$failed) { ?>
    <meta http-equiv="refresh" content="1">
<?php } ?>
    <title><?php echo $e($texts['schema_title']); ?></title>
<?php if ($stylesheet !== null) { ?>
    <link rel="stylesheet" href="<?php echo $e($stylesheet); ?>">
<?php } ?>
</head>
<body class="d-flex flex-column">
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="card card-md">
            <div class="card-body">
                <h1 class="h2 text-center mb-4"><?php echo $e($texts['schema_heading']); ?></h1>
                <p><?php echo $e($position); ?></p>
<?php if ($progress->step !== null) { ?>
                <p class="text-secondary"><?php echo $e(strtr($texts['schema_name'], ['%step%' => $progress->step])); ?></p>
<?php } ?>
<?php if ($failed) { ?>
                <div class="alert alert-danger" role="alert"><?php echo $e(strtr($texts['schema_failed'], ['%error%' => (string) $progress->error])); ?></div>
                <a class="btn btn-primary" href="/"><?php echo $e($texts['schema_retry']); ?></a>
<?php } ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
