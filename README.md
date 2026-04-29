
Overview
====================================

This project is a lightweight CMS that serves as a tool to provide a non-static website. Its name is derived from the game BZFlag and is an abbreviation for BZFlag Open Web League.

In essence, it consists of a loader that loads an add-on for almost any address. The add-ons handle the output and are supposed to be programmed to fit the need.

Target audience: People with PHP/MySQL and Apache2 or Lighttpd experience who want to host a website.

## Installation & Setup

To run this project locally, ensure you have Docker and Docker Compose installed. The project uses a `Makefile` to simplify common commands.

1. **Clone the repository** and navigate into the project directory.
2. **Start the containers:**
   ```bash
   make up
   ```
3. **Install dependencies** (runs `composer install` inside the PHP container):
   ```bash
   make install
   ```

### Useful Commands

*   `make down`: Stop the project containers.
*   `make php-shell`: Open a bash shell in the PHP container (useful for running Symfony commands).
*   `make run-tests`: Run both the PHPUnit and Playwright E2E test suites.
