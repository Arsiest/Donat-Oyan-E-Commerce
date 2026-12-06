<?php
require_once 'config/db.php';

try {
    // 1. Create Tables
    $sql = file_get_contents('database.sql');
    if ($sql) {
        $pdo->exec($sql);
    }
    
    // 2. Seed Categories
    $stmt = $pdo->query("SELECT COUNT(*) FROM categories");
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO categories (name) VALUES ('Donuts'), ('Drinks'), ('Boxes')");
    }
    
    // 3. Seed Products
    $stmt = $pdo->query("SELECT COUNT(*) FROM products");
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO products (category_id, name, price, description, image_url) VALUES 
            (1, 'Chocolate Boom', 5000.00, 'Donut with chocolate icing, sprinkles and milk chocolate inside', 'https://plus.unsplash.com/premium_photo-1672846027103-a50797886f99?q=80&w=500&auto=format&fit=crop'),
            (1, 'Matcha Dream', 5000.00, 'Donut with matcha green tea icing and roasted almonds', 'https://images.unsplash.com/photo-1741615312645-6111cdab142e?q=80&w=500&auto=format&fit=crop'),
            (1, 'Vanilla Blast', 5000.00, 'Donut with rich vanilla icing and caramel drizzle', 'https://images.unsplash.com/photo-1609873539763-7392929b4c9f?q=80&w=500&auto=format&fit=crop'),
            (2, 'Iced Caramel', 15000.00, 'Refreshing cold brew coffee topped with caramel syrup and a splash of milk', 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?q=80&w=300&auto=format&fit=crop'),
            (2, 'Berry Shake', 18000.00, 'Creamy milkshake blended with fresh strawberries and whipped cream', 'https://images.unsplash.com/photo-1572490122747-3968b75cc699?q=80&w=300&auto=format&fit=crop'),
            (3, 'Half Dozen', 28000.00, 'Choose any 6 donuts from our menu to share with friends', 'https://images.unsplash.com/photo-1630263380312-939c12d9d09f?q=80&w=500&auto=format&fit=crop'),
            (3, 'Party Box', 52000.00, 'The ultimate donut experience. 12 assorted donuts perfect for any celebration', 'https://images.unsplash.com/photo-1527515637462-cff94eecc1ac?q=80&w=300&auto=format&fit=crop')
        ");
    }
    
    echo "<h1>System Setup Complete!</h1>";
    echo "<p>Database tables and dummy products have been created successfully.</p>";
    echo "<a href='index.php'>Go to Homepage</a>";
    
} catch(PDOException $e) {
    echo "Error during setup: " . $e->getMessage();
}
?>
