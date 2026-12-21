<?php
/**
 * The refusal page: the files are older than the installed version. Variables: $texts, $stylesheet, $installed.
 *
 * @var array<string, string> $texts
 * @var string|null           $stylesheet
 * @var string                $installed
 */
$e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $e($texts['update_refused_title']); ?></title>
<?php if ($stylesheet !== null) { ?>
    <link rel="stylesheet" href="<?php echo $e($stylesheet); ?>">
<?php } ?>
</head>
<body class="d-flex flex-column">
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="card card-md">
            <div class="card-body text-center">
                <h1 class="h2 mb-4"><?php echo $e($texts['update_refused_title']); ?></h1>
                <p><?php echo $e(strtr($texts['update_refused_text'], ['%installed%' => $installed, '%files%' => Vereinshafen\Core\Version::CURRENT])); ?></p>
            </div>
        </div>
    </div>
</div>
</body>
</html>
