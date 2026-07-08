<?php
require_once '../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/fuel_functions.php';

checkAuth();

if ($_SESSION['user_role'] !== 'admin') {
    die("Access denied");
}

$error = "";

/*
|--------------------------------------------------------------------------
| LOAD PUMPS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT pumps.*, fuel_tanks.tank_name, fuel_tanks.current_level, fuel_tanks.capacity,
           fuel_types.name AS fuel_name,
           fuel_types.price_per_liter
    FROM pumps
    INNER JOIN fuel_tanks ON pumps.tank_id = fuel_tanks.id
    INNER JOIN fuel_types ON fuel_tanks.fuel_type_id = fuel_types.id
    WHERE pumps.status = 1
");

$stmt->execute();
$pumps = $stmt->fetchAll();

/*
|--------------------------------------------------------------------------
| HANDLE SALE SUBMISSION
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $pump_id = (int)$_POST['pump_id'];
    $liters  = (float)$_POST['liters'];
    $payment = $_POST['payment_method'] ?? 'cash';

    if ($pump_id <= 0 || $liters <= 0) {
        $error = "Pump and liters are required.";
    } else {

        /*
        |--------------------------------------------------------------------------
        | GET PUMP + TANK INFO
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT pumps.tank_id,
                   fuel_tanks.current_level,
                   fuel_tanks.capacity,
                   fuel_tanks.fuel_type_id,
                   fuel_types.price_per_liter
            FROM pumps
            INNER JOIN fuel_tanks ON pumps.tank_id = fuel_tanks.id
            INNER JOIN fuel_types ON fuel_tanks.fuel_type_id = fuel_types.id
            WHERE pumps.id = ?
        ");

        $stmt->execute([$pump_id]);
        $data = $stmt->fetch();

        if (!$data) {
            $error = "Invalid pump selected.";
        } else {

            $price = (float)$data['price_per_liter'];
            $total = $liters * $price;

            $new_level = $data['current_level'] - $liters;

            /*
            |--------------------------------------------------------------------------
            | VALIDATION
            |--------------------------------------------------------------------------
            */

            if ($new_level < 0) {
                $error = "Not enough fuel in tank.";
            } else {

                /*
                |--------------------------------------------------------------------------
                | UPDATE TANK STOCK
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    UPDATE fuel_tanks
                    SET current_level = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $new_level,
                    $data['tank_id']
                ]);

                /*
                |--------------------------------------------------------------------------
                | INSERT SALE
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    INSERT INTO sales
                    (fuel_type_id, pump_id, liters, price_per_liter, total_amount, payment_method)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $data['fuel_type_id'],
                    $pump_id,
                    $liters,
                    $price,
                    $total,
                    $payment
                ]);

                /*
                |--------------------------------------------------------------------------
                | SYNC FUEL INVENTORY
                |--------------------------------------------------------------------------
                */

                updateFuelStock($pdo, $data['fuel_type_id']);

                header("Location: index.php");
                exit;
            }
        }
    }
}
?>

<?php include ROOT_PATH . '/includes/header.php'; ?>
<?php include ROOT_PATH . '/includes/sidebar.php'; ?>

<div class="main-content">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>New Sale</h4>
        <a href="index.php" class="btn btn-secondary btn-sm">Back</a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="mb-3">
                    <label>Pump</label>
                    <select name="pump_id" class="form-select" required>
                        <option value="">Select Pump</option>

                        <?php foreach ($pumps as $pump): ?>
                            <option value="<?= $pump['id'] ?>">
                                <?= htmlspecialchars($pump['pump_name']) ?>
                                (<?= htmlspecialchars($pump['fuel_name']) ?>)
                                - <?= number_format($pump['current_level'], 0) ?>L available
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="mb-3">
                    <label>Liters</label>
                    <input type="number" step="0.01" name="liters" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label>Payment Method</label>
                    <select name="payment_method" class="form-select">
                        <option value="cash">Cash</option>
                        <option value="card">Card</option>
                        <option value="credit">Credit</option>
                    </select>
                </div>

                <button class="btn btn-success">
                    Complete Sale
                </button>

            </form>

        </div>
    </div>

</div>

<?php include ROOT_PATH . '/includes/footer.php'; ?>