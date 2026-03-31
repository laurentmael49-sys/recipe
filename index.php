<?php
session_start();

// Database configuration
$host = 'localhost';
$dbname = 'recipe_platform';
$username = 'root';
$password = '';

// Create database connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    // If database doesn't exist, create it
    try {
        $pdo = new PDO("mysql:host=$host", $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Create database
        $pdo->exec("CREATE DATABASE IF NOT EXISTS $dbname");
        $pdo->exec("USE $dbname");
        
        // Create users table
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) UNIQUE NOT NULL,
            email VARCHAR(255) UNIQUE,
            password VARCHAR(255) NOT NULL,
            display_name VARCHAR(100),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        
        // Create recipes table (simplified - no image_url for now)
        $pdo->exec("CREATE TABLE IF NOT EXISTS recipes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            ingredients TEXT,
            instructions TEXT,
            prep_time INT DEFAULT 30,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");
        
        // Create favorites table
        $pdo->exec("CREATE TABLE IF NOT EXISTS favorites (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            recipe_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON DELETE CASCADE,
            UNIQUE KEY unique_favorite (user_id, recipe_id)
        )");
        
        // Insert demo user (password: 123)
        $check = $pdo->prepare("SELECT id FROM users WHERE username = 'demo'");
        $check->execute();
        if (!$check->fetch()) {
            $hash = password_hash('123', PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, email, display_name, password) VALUES (?, ?, ?, ?)");
            $stmt->execute(['demo', 'demo@recipe.com', 'Chef Demo', $hash]);
            $userId = $pdo->lastInsertId();
            
            // Insert demo recipes (no images for simplicity)
            $pdo->prepare("INSERT INTO recipes (user_id, title, description, ingredients, instructions, prep_time) VALUES 
                (?, 'Classic Margherita Pizza', 'Simple and delicious pizza with fresh basil and mozzarella cheese.', 
                 'Pizza dough, tomato sauce, mozzarella cheese, fresh basil, olive oil',
                 '1. Preheat oven to 220°C\n2. Roll out pizza dough\n3. Spread tomato sauce\n4. Add mozzarella\n5. Bake for 12-15 minutes\n6. Top with fresh basil',
                 30),
                (?, 'Spicy Chickpea Curry', 'Vegan comfort meal with aromatic Indian spices.', 
                 'Chickpeas, coconut milk, onion, garlic, ginger, tomatoes, curry powder, cumin',
                 '1. Sauté onion, garlic and ginger\n2. Add curry powder and cumin\n3. Add tomatoes\n4. Add chickpeas and coconut milk\n5. Simmer for 15-20 minutes',
                 25),
                (?, 'Garlic Butter Shrimp', 'Quick shrimp in garlic butter sauce.', 
                 'Shrimp, butter, garlic, lemon juice, parsley, salt, pepper',
                 '1. Pat shrimp dry\n2. Melt butter in skillet\n3. Add garlic\n4. Add shrimp, cook 2-3 minutes per side\n5. Add lemon juice\n6. Garnish with parsley',
                 15)"
            )->execute([$userId, $userId, $userId]);
        }
        
    } catch(PDOException $ex) {
        die("Database setup error: " . $ex->getMessage());
    }
}
// Handle login
if (isset($_POST['login'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['display_name'] = $user['display_name'] ?: $user['username'];
        header('Location: index.php?page=recipes');
        exit;
    } else {
        $error = "Invalid username or password! (Use: demo / 123)";
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

// Handle add recipe
if (isset($_POST['add_recipe']) && isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("INSERT INTO recipes (user_id, title, description, ingredients, instructions, prep_time) 
                          VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $_SESSION['user_id'],
        $_POST['title'],
        $_POST['description'],
        $_POST['ingredients'],
        $_POST['instructions'],
        $_POST['prep_time']
    ]);
    $success = "Recipe added successfully!";
}

// Handle toggle favorite via AJAX
if (isset($_POST['ajax']) && $_POST['ajax'] == 'favorite' && isset($_SESSION['user_id'])) {
    $recipe_id = $_POST['recipe_id'];
    $user_id = $_SESSION['user_id'];
    
    $check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND recipe_id = ?");
    $check->execute([$user_id, $recipe_id]);
    
    if ($check->fetch()) {
        $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND recipe_id = ?")->execute([$user_id, $recipe_id]);
        echo json_encode(['favorited' => false]);
    } else {
        $pdo->prepare("INSERT INTO favorites (user_id, recipe_id) VALUES (?, ?)")->execute([$user_id, $recipe_id]);
        echo json_encode(['favorited' => true]);
    }
    exit;
}

// Get current page
$page = isset($_GET['page']) ? $_GET['page'] : 'login';
if (!isset($_SESSION['user_id']) && $page != 'login') {
    $page = 'login';
}

// Get recipes for current page
$recipes = [];
$favorites = [];
$searchResults = [];

if ($page == 'recipes') {
    $stmt = $pdo->query("SELECT r.*, u.display_name as author 
                         FROM recipes r 
                         JOIN users u ON r.user_id = u.id 
                         ORDER BY r.created_at DESC");
    $recipes = $stmt->fetchAll();
} elseif ($page == 'favorites' && isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT r.*, u.display_name as author 
                          FROM recipes r 
                          JOIN users u ON r.user_id = u.id 
                          JOIN favorites f ON r.id = f.recipe_id 
                          WHERE f.user_id = ? 
                          ORDER BY f.created_at DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $favorites = $stmt->fetchAll();
}

// Handle search
if (isset($_POST['search'])) {
    $query = "%{$_POST['search_query']}%";
    $stmt = $pdo->prepare("SELECT r.*, u.display_name as author 
                          FROM recipes r 
                          JOIN users u ON r.user_id = u.id 
                          WHERE r.title LIKE ? OR r.description LIKE ? OR r.ingredients LIKE ?");
    $stmt->execute([$query, $query, $query]);
    $searchResults = $stmt->fetchAll();
}

// Get user stats
$userStats = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as recipes FROM recipes WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $userStats['recipes'] = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) as favorites FROM favorites WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $userStats['favorites'] = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FlavorHub - Recipe Platform</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #fef5e8;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #f97316, #f15a24);
            color: white;
            padding: 25px;
            text-align: center;
        }

        .header h1 {
            font-size: 2rem;
            margin-bottom: 5px;
        }

        .nav {
            display: flex;
            gap: 5px;
            background: white;
            padding: 15px;
            border-bottom: 2px solid #f0e0d0;
            flex-wrap: wrap;
            justify-content: center;
        }

        .nav a {
            padding: 10px 25px;
            text-decoration: none;
            color: #333;
            border-radius: 25px;
            transition: 0.3s;
            font-weight: 500;
        }

        .nav a.active {
            background: #f97316;
            color: white;
        }

        .nav a:hover {
            background: #ffe0cc;
        }

        .content {
            padding: 30px;
            min-height: 500px;
        }

        .recipes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }

        .recipe-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            transition: 0.3s;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            border: 1px solid #ffe0cc;
        }

        .recipe-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.12);
        }

        .recipe-icon {
            background: linear-gradient(135deg, #ffb347, #ff8c00);
            padding: 25px;
            text-align: center;
            font-size: 48px;
        }

        .card-content {
            padding: 20px;
        }

        .card-title {
            font-size: 1.3rem;
            font-weight: bold;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .fav-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #ccc;
            transition: 0.2s;
            padding: 5px;
        }

        .fav-btn.active {
            color: #ff4444;
        }

        .recipe-description {
            color: #666;
            margin: 10px 0;
            line-height: 1.5;
        }

        .recipe-meta {
            margin: 12px 0;
            font-size: 13px;
            color: #888;
            display: flex;
            gap: 15px;
        }

        details {
            margin-top: 12px;
        }

        summary {
            cursor: pointer;
            color: #f97316;
            font-weight: 500;
            font-size: 13px;
        }

        .form-card {
            max-width: 600px;
            margin: 0 auto;
            background: #fef9f0;
            padding: 30px;
            border-radius: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        input, textarea, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ffd9b5;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        textarea {
            resize: vertical;
            min-height: 80px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #333;
        }

        button, .btn {
            background: #f97316;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 25px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: 0.3s;
        }

        button:hover, .btn:hover {
            background: #e2620c;
        }

        .search-box {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
        }

        .search-box input {
            flex: 1;
        }

        .empty {
            text-align: center;
            padding: 60px;
            color: #999;
            background: #fef9f0;
            border-radius: 20px;
        }

        .requirements {
            background: #fef5e8;
            padding: 25px;
            border-radius: 15px;
            margin-top: 25px;
        }

        .requirements h3 {
            margin-bottom: 15px;
            color: #f97316;
        }

        .requirements li {
            margin: 12px 0;
            list-style: none;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert {
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .alert-error {
            background: #ffe0e0;
            color: #c00;
            border: 1px solid #ffb3b3;
        }

        .alert-success {
            background: #e0ffe0;
            color: #080;
            border: 1px solid #b3ffb3;
        }

        .stats {
            display: flex;
            gap: 20px;
            margin: 20px 0;
        }

        .stat-card {
            background: #fef5e8;
            padding: 20px;
            border-radius: 15px;
            text-align: center;
            flex: 1;
        }

        .stat-card h3 {
            font-size: 2rem;
            color: #f97316;
        }

        footer {
            text-align: center;
            padding: 20px;
            background: #fef5e8;
            color: #888;
        }

        @media (max-width: 768px) {
            .content {
                padding: 20px;
            }
            .recipes-grid {
                grid-template-columns: 1fr;
            }
            .nav a {
                padding: 8px 15px;
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>🍳 FlavorHub</h1>
        <p>Recipe Platform | Student: ESSONO EBELLA LAURENT MAEL</p>
        <?php if(isset($_SESSION['username'])): ?>
            <div style="margin-top: 10px;">
                <span>👤 Welcome, <?php echo htmlspecialchars($_SESSION['display_name']); ?>!</span>
                <a href="?logout=1" style="color: white; margin-left: 15px;">🚪 Logout</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if(isset($_SESSION['username'])): ?>
    <div class="nav">
        <a href="?page=recipes" class="<?php echo $page == 'recipes' ? 'active' : ''; ?>">📋 All Recipes</a>
        <a href="?page=add" class="<?php echo $page == 'add' ? 'active' : ''; ?>">➕ Add Recipe</a>
        <a href="?page=favorites" class="<?php echo $page == 'favorites' ? 'active' : ''; ?>">❤️ Favorites</a>
        <a href="?page=search" class="<?php echo $page == 'search' ? 'active' : ''; ?>">🔍 Search</a>
        <a href="?page=profile" class="<?php echo $page == 'profile' ? 'active' : ''; ?>">👤 Profile | Requirements</a>
    </div>
    <?php endif; ?>

    <div class="content">
        <?php if(isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if(isset($success)): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        <!-- LOGIN PAGE -->
        <?php if($page == 'login'): ?>
            <div class="form-card">
                <h2 style="text-align: center;">Welcome to FlavorHub!</h2>
                <p style="text-align: center; margin-bottom: 25px;">Sign in to explore amazing recipes</p>
                <form method="POST">
                    <div class="form-group">
                        <label>Username or Email</label>
                        <input type="text" name="username" placeholder="Enter username" required>
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" placeholder="Enter password" required>
                    </div>
                    <button type="submit" name="login" style="width: 100%;">🔐 Login</button>
                </form>
                <p style="text-align: center; margin-top: 20px; color: #888;">
                    Demo: <strong>demo</strong> / <strong>123</strong>
                </p>
            </div>
        <?php endif; ?>

        <!-- RECIPES PAGE -->
        <?php if($page == 'recipes' && isset($_SESSION['username'])): ?>
            <h2>📖 All Recipes <span style="font-size: 14px; color: #888;">(<?php echo count($recipes); ?> recipes)</span></h2>
            <div class="recipes-grid">
                <?php if(empty($recipes)): ?>
                    <div class="empty">No recipes yet. Be the first to add one! ➕</div>
                <?php else: ?>
                    <?php foreach($recipes as $recipe): ?>
                        <div class="recipe-card">
                            <div class="recipe-icon">
                                <?php
                                $icons = ['🍕', '🍔', '🍲', '🥗', '🍝', '🍛', '🍤', '🍰', '🥘', '🍜'];
                                $icon = $icons[array_rand($icons)];
                                echo $icon;
                                ?>
                            </div>
                            <div class="card-content">
                                <div class="card-title">
                                    <span><?php echo htmlspecialchars($recipe['title']); ?></span>
                                    <button class="fav-btn <?php 
                                        $check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND recipe_id = ?");
                                        $check->execute([$_SESSION['user_id'], $recipe['id']]);
                                        echo $check->fetch() ? 'active' : '';
                                    ?>" onclick="toggleFavorite(<?php echo $recipe['id']; ?>, this)">
                                        ❤️
                                    </button>
                                </div>
                                <div class="recipe-description">
                                    <?php echo htmlspecialchars(substr($recipe['description'], 0, 100)); ?>...
                                </div>
                                <div class="recipe-meta">
                                    <span>⏱️ <?php echo $recipe['prep_time']; ?> min</span>
                                    <span>👨‍🍳 <?php echo htmlspecialchars($recipe['author']); ?></span>
                                </div>
                                <details>
                                    <summary>📝 View Full Recipe</summary>
                                    <p style="margin-top: 12px;"><strong>🥗 Ingredients:</strong><br><?php echo nl2br(htmlspecialchars($recipe['ingredients'])); ?></p>
                                    <p style="margin-top: 12px;"><strong>👨‍🍳 Instructions:</strong><br><?php echo nl2br(htmlspecialchars($recipe['instructions'])); ?></p>
                                </details>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <!-- ADD RECIPE PAGE -->
        <?php if($page == 'add' && isset($_SESSION['username'])): ?>
            <div class="form-card">
                <h2>✨ Share Your Recipe</h2>
                <p style="margin-bottom: 20px; color: #666;">Share your culinary creation with the community!</p>
                <form method="POST">
                    <div class="form-group">
                        <label>Recipe Title *</label>
                        <input type="text" name="title" placeholder="e.g., Creamy Garlic Pasta" required>
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="3" placeholder="Brief description of your recipe..."></textarea>
                    </div>
                    <div class="form-group">
                        <label>Ingredients *</label>
                        <textarea name="ingredients" rows="5" placeholder="List all ingredients...&#10;Example:&#10;• 500g pasta&#10;• 4 garlic cloves&#10;• 200ml cream" required></textarea>
                    </div>
                    <div class="form-group">
                        <label>Instructions *</label>
                        <textarea name="instructions" rows="6" placeholder="Step by step instructions..." required></textarea>
                    </div>
                    <div class="form-group">
                        <label>Prep Time (minutes)</label>
                        <input type="number" name="prep_time" value="30">
                    </div>
                    <button type="submit" name="add_recipe" style="width: 100%;">📤 Publish Recipe</button>
                </form>
            </div>
        <?php endif; ?>

        <!-- FAVORITES PAGE -->
        <?php if($page == 'favorites' && isset($_SESSION['username'])): ?>
            <h2>❤️ My Favorite Recipes <span style="font-size: 14px; color: #888;">(<?php echo count($favorites); ?> favorites)</span></h2>
            <div class="recipes-grid">
                <?php if(empty($favorites)): ?>
                    <div class="empty">No favorite recipes yet. Click ❤️ on recipes you like!</div>
                <?php else: ?>
                    <?php foreach($favorites as $recipe): ?>
                        <div class="recipe-card">
                            <div class="recipe-icon">
                                <?php
                                $icons = ['🍕', '🍔', '🍲', '🥗', '🍝', '🍛', '🍤', '🍰'];
                                echo $icons[array_rand($icons)];
                                ?>
                            </div>
                            <div class="card-content">
                                <div class="card-title">
                                    <span><?php echo htmlspecialchars($recipe['title']); ?></span>
                                    <button class="fav-btn active" onclick="toggleFavorite(<?php echo $recipe['id']; ?>, this)">
                                        ❤️
                                    </button>
                                </div>
                                <div class="recipe-description">
                                    <?php echo htmlspecialchars(substr($recipe['description'], 0, 100)); ?>
                                </div>
                                <div class="recipe-meta">
                                    <span>⏱️ <?php echo $recipe['prep_time']; ?> min</span>
                                    <span>👨‍🍳 <?php echo htmlspecialchars($recipe['author']); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <!-- SEARCH PAGE -->
        <?php if($page == 'search' && isset($_SESSION['username'])): ?>
            <h2>🔍 Search Recipes</h2>
            <form method="POST" class="search-box">
                <input type="text" name="search_query" placeholder="Search by title, ingredients, or description..." value="<?php echo isset($_POST['search_query']) ? htmlspecialchars($_POST['search_query']) : ''; ?>">
                <button type="submit" name="search">🔍 Search</button>
            </form>
            
            <?php if(isset($_POST['search'])): ?>
                <h3>Results: <?php echo count($searchResults); ?> recipe(s) found</h3>
                <div class="recipes-grid">
                    <?php if(empty($searchResults)): ?>
                        <div class="empty">No recipes found for "<?php echo htmlspecialchars($_POST['search_query']); ?>"</div>
                    <?php else: ?>
                        <?php foreach($searchResults as $recipe): ?>
                            <div class="recipe-card">
                                <div class="recipe-icon">
                                    <?php
                                    $icons = ['🍕', '🍔', '🍲', '🥗', '🍝', '🍛'];
                                    echo $icons[array_rand($icons)];
                                    ?>
                                </div>
                                <div class="card-content">
                                    <div class="card-title">
                                        <span><?php echo htmlspecialchars($recipe['title']); ?></span>
                                        <button class="fav-btn <?php 
                                            $check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND recipe_id = ?");
                                            $check->execute([$_SESSION['user_id'], $recipe['id']]);
                                            echo $check->fetch() ? 'active' : '';
                                        ?>" onclick="toggleFavorite(<?php echo $recipe['id']; ?>, this)">
                                            ❤️
                                        </button>
                                    </div>
                                    <div class="recipe-description">
                                        <?php echo htmlspecialchars(substr($recipe['description'], 0, 100)); ?>
                                    </div>
                                    <div class="recipe-meta">
                                        <span>⏱️ <?php echo $recipe['prep_time']; ?> min</span>
                                        <span>👨‍🍳 <?php echo htmlspecialchars($recipe['author']); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- PROFILE PAGE -->
        <?php if($page == 'profile' && isset($_SESSION['username'])): ?>
            <div class="form-card">
                <div style="text-align: center;">
                    <span style="font-size: 64px;">👨‍🍳</span>
                    <h2><?php echo htmlspecialchars($_SESSION['display_name']); ?>'s Profile</h2>
                    <p style="color: #888;">@<?php echo htmlspecialchars($_SESSION['username']); ?></p>
                </div>
                
                <div class="stats">
                    <div class="stat-card">
                        <h3><?php echo $userStats['recipes']; ?></h3>
                        <p>📝 Recipes Created</p>
                    </div>
                    <div class="stat-card">
                        <h3><?php echo $userStats['favorites']; ?></h3>
                        <p>❤️ Favorite Recipes</p>
                    </div>
                </div>
                
                <div class="requirements">
                    <h3>✅ Assignment Requirements - All Completed</h3>
                    <ul>
                        <li>✓ <strong>Login Screen/Feature</strong> - Secure PHP authentication</li>
                        <li>✓ <strong>Recipes Screen/Feature</strong> - View all recipes from MySQL</li>
                        <li>✓ <strong>Add Recipe Screen/Feature</strong> - Create new recipes</li>
                        <li>✓ <strong>Favorites Screen/Feature</strong> - Save favorite recipes</li>
                        <li>✓ <strong>Search Screen/Feature</strong> - Search recipes</li>
                        <li>✓ <strong>Profile | Requirements Screen/Feature</strong> - User profile + checklist</li>
                    </ul>
                    <hr style="margin: 20px 0; border-color: #ffd9b5;">
                    <p><strong>Student:</strong> ESSONO EBELLA LAURENT MAEL</p>
                    <p><strong>Project:</strong> Recipe Platform - Full Stack Implementation</p>
                    <p><strong>Database:</strong> MySQL with users, recipes, favorites tables</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <footer>
        🍽️ FlavorHub Recipe Platform | All 6 Requirements Implemented
    </footer>
</div>

<script>
function toggleFavorite(recipeId, button) {
    fetch(window.location.href, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'ajax=favorite&recipe_id=' + recipeId
    })
    .then(response => response.json())
    .then(data => {
        if (data.favorited) {
            button.classList.add('active');
        } else {
            button.classList.remove('active');
        }
        if (window.location.href.includes('page=favorites')) {
            location.reload();
        }
    });
}
</script>
</body>
</html>