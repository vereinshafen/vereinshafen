<?php
/**
 * The installer page. Variables: $texts, $problems, $form, $drivers, $error, $stylesheet.
 *
 * @var array<string, string> $texts
 * @var list<string>          $problems
 * @var array<string, string> $form
 * @var list<string>          $drivers
 * @var string|null           $error
 * @var string|null           $stylesheet
 */
$e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $e($texts['title']); ?></title>
<?php if ($stylesheet !== null) { ?>
    <link rel="stylesheet" href="<?php echo $e($stylesheet); ?>">
<?php } ?>
</head>
<body class="d-flex flex-column">
<div class="page page-center">
    <div class="container container-tight py-4">
        <div class="card card-md">
            <div class="card-body">
<?php if ($problems !== []) { ?>
                <h1 class="h2 text-center mb-4"><?php echo $e($texts['requirements_heading']); ?></h1>
                <p><?php echo $e($texts['requirements_intro']); ?></p>
                <ul>
<?php foreach ($problems as $problem) { ?>
                    <li><?php echo $e($problem); ?></li>
<?php } ?>
                </ul>
<?php } else { ?>
                <h1 class="h2 text-center mb-4"><?php echo $e($texts['heading']); ?></h1>
                <p><?php echo $e($texts['intro']); ?></p>
<?php if ($error !== null) { ?>
                <div class="alert alert-danger" role="alert"><?php echo $e($error); ?></div>
<?php } ?>
                <form method="post" action="">
                    <div class="mb-3">
                        <label class="form-label" for="driver"><?php echo $e($texts['driver']); ?></label>
                        <select class="form-select" id="driver" name="driver">
<?php foreach ($drivers as $driver) { ?>
                            <option value="<?php echo $e($driver); ?>"<?php echo $form['driver'] === $driver ? ' selected' : ''; ?>><?php echo $e($texts['driver_' . $driver]); ?></option>
<?php } ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="host"><?php echo $e($texts['host']); ?></label>
                        <input class="form-control" id="host" name="host" value="<?php echo $e($form['host']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="port"><?php echo $e($texts['port']); ?></label>
                        <input class="form-control" id="port" name="port" inputmode="numeric" value="<?php echo $e($form['port']); ?>">
                        <div class="form-hint"><?php echo $e($texts['port_help']); ?></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="name"><?php echo $e($texts['name']); ?></label>
                        <input class="form-control" id="name" name="name" value="<?php echo $e($form['name']); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="user"><?php echo $e($texts['user']); ?></label>
                        <input class="form-control" id="user" name="user" value="<?php echo $e($form['user']); ?>" autocomplete="off" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password"><?php echo $e($texts['password']); ?></label>
                        <input class="form-control" id="password" name="password" type="password" autocomplete="off">
                    </div>
                    <button class="btn btn-primary w-100" type="submit"><?php echo $e($texts['submit']); ?></button>
                </form>
<?php } ?>
            </div>
        </div>
    </div>
</div>
</body>
</html>
