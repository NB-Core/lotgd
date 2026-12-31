# Aurora Minimal

Aurora Minimal is a pared-down variant of the Aurora skin designed for deployments that prefer a clean, text-first presentation. It ships without decorative image assets, relying on a neutral palette and simple typography so it loads quickly and adapts cleanly to constrained hosting environments.

## Key differences
- No background or navigation imagery; the layout uses semantic HTML and system fonts for a lightweight footprint.
- Streamlined navigation markup that avoids decorative wrappers, making it easier to customise with your own CSS.
- Balanced styling that keeps the interface legible across desktop, tablet, and mobile viewports.

## Installation
1. Copy the `aurora_minimal` directory into your `templates_twig` folder if it is not already present.
2. The skin is found by its directory; no cache has to be cleared. After editing its files in production
   (`APP_ENV=production`), delete the `twig/` directory below the data cache path.

## Selecting the skin
1. Log in to your game as an administrator.
2. Open the game settings (`configuration.php`) and set the default template (`defaultskin`) to **Aurora Minimal**.
3. Save.

This changes the skin for players who have not chosen one. A player with a choice of their own keeps it until they
pick another in the preferences or on the home page.
