# Makefile for MultiCompany, a FacturaScripts plugin.
# Docker is used for the development environment and the test suite.

.PHONY: help up upd down pull build shell clean package enable-plugin rebuild deploy lint format test test-e2e logs ps fresh check-docker

# Define SED_INPLACE based on the operating system
ifeq ($(shell uname), Darwin)
  SED_INPLACE = sed -i ''
else
  SED_INPLACE = sed -i
endif

# Detect the operating system
ifeq ($(OS),Windows_NT)
    ifdef MSYSTEM
        SYSTEM_OS := unix
    else ifdef CYGWIN
        SYSTEM_OS := unix
    else
        SYSTEM_OS := windows
    endif
else
    SYSTEM_OS := unix
endif

PLUGIN_NAME = MultiCompany
CONTAINER = facturascripts

# Check if Docker is running
check-docker:
ifeq ($(SYSTEM_OS),windows)
	@echo "Detected system: Windows (cmd, powershell)"
	@docker version > NUL 2>&1 || (echo. & echo Error: Docker is not running. Please make sure Docker is installed and running. & echo. & exit 1)
else
	@echo "Detected system: Unix (Linux/macOS/Cygwin/MinGW)"
	@docker version > /dev/null 2>&1 || (echo "" && echo "Error: Docker is not running. Please make sure Docker is installed and running." && echo "" && exit 1)
endif

# Start Docker containers in interactive mode
up: check-docker
	docker compose up --remove-orphans

# Start Docker containers in background mode/daemon
upd: check-docker
	docker compose up --detach --remove-orphans

# Stop and remove Docker containers
down: check-docker
	docker compose down

# Pull the latest images from the registry
pull: check-docker
	docker compose pull

# Build or rebuild Docker containers
build: check-docker
	docker compose build

# Open a shell inside the facturascripts container
shell: check-docker
	docker compose exec $(CONTAINER) sh

# Clean up and stop Docker containers, removing volumes and orphan containers
# Only for this isolated development environment.
clean: check-docker
	docker compose down -v --remove-orphans

# Generate dist/MultiCompany-VERSION.zip with a top-level MultiCompany/ folder
package:
	@if [ -z "$(VERSION)" ]; then \
		echo "Error: VERSION not specified. Use 'make package VERSION=1.2'"; \
		exit 1; \
	fi
	@case "$(VERSION)" in \
		[0-9]|[0-9].[0-9]|[0-9][0-9]|[0-9][0-9].[0-9]) ;; \
		*) echo "Error: FacturaScripts only accepts integer or one-decimal versions (e.g. 1 or 1.2)"; exit 1 ;; \
	esac
	@echo "Building $(PLUGIN_NAME)-$(VERSION).zip..."
	@rm -rf dist/stage
	@mkdir -p dist/stage/$(PLUGIN_NAME)
	@tar --exclude='./.git' --exclude='./.github' --exclude='./.gitignore' --exclude='./.gitattributes' \
		--exclude='./dist' --exclude='./vendor' --exclude='./node_modules' --exclude='./.DS_Store' \
		--exclude='./Test' --exclude='./docs' --exclude='./docker' --exclude='./phpcs.xml' \
		--exclude='./phpunit-coverage.xml' --exclude='./codecov.yml' --exclude='./.php-cs-fixer.php' \
		--exclude='./.php-cs-fixer.cache' --exclude='./Makefile' --exclude='./docker-compose.yml' \
		--exclude='./blueprint.json' --exclude='./bin' -cf - . | tar -xf - -C dist/stage/$(PLUGIN_NAME)
	@# Demo-only code never ships in production packages
	@rm -f dist/stage/$(PLUGIN_NAME)/Controller/MultiCompanyDemo.php \
		dist/stage/$(PLUGIN_NAME)/View/MultiCompanyDemo.html.twig \
		dist/stage/$(PLUGIN_NAME)/Lib/DemoData.php \
		dist/stage/$(PLUGIN_NAME)/Model/MultiCompanyDemoRecord.php \
		dist/stage/$(PLUGIN_NAME)/Table/multicompany_demo.xml
	@rm -rf dist/stage/$(PLUGIN_NAME)/Assets/IMG
	@$(SED_INPLACE) 's/^\(version[[:space:]]*=[[:space:]]*\).*$$/\1$(VERSION)/' dist/stage/$(PLUGIN_NAME)/facturascripts.ini
	@rm -f dist/$(PLUGIN_NAME)-$(VERSION).zip
	@cd dist/stage && zip -qr ../$(PLUGIN_NAME)-$(VERSION).zip $(PLUGIN_NAME)
	@rm -rf dist/stage
	@echo "Package created: dist/$(PLUGIN_NAME)-$(VERSION).zip"

# Enable the plugin in FacturaScripts
enable-plugin: check-docker
	@echo "Enabling $(PLUGIN_NAME) plugin..."
	@docker compose exec $(CONTAINER) sh -c "cd /var/www/html && php84 index.php"
	@echo "Plugin enabled! Access FacturaScripts at http://localhost:8080"
	@echo "Login with admin/admin"

# Rebuild FacturaScripts dynamic classes and redeploy plugins
deploy: check-docker
	@echo "Deploying plugins..."
	@docker compose exec -T $(CONTAINER) sh -c 'cd /var/www/html && php84 -r "define(\"FS_FOLDER\", \"/var/www/html\"); require \"vendor/autoload.php\"; require \"config.php\"; \FacturaScripts\Core\Kernel::init(); \FacturaScripts\Core\Plugins::deploy(true, true); echo \"Deployed\n\";"'
	@echo "Deploy complete!"

# Backwards-compatible alias used by the template
rebuild: deploy

# Run PHP CodeSniffer to check code style
lint: check-docker upd
	@echo "Running PHP CodeSniffer..."
	@echo ""
	@docker compose exec $(CONTAINER) sh -c 'mkdir -p /tmp/fs-devtools && cd /tmp/fs-devtools && if [ ! -f vendor/bin/phpcs ]; then php84 /usr/local/bin/composer require --dev squizlabs/php_codesniffer --no-interaction; fi'
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html && php84 /tmp/fs-devtools/vendor/bin/phpcs --standard=Plugins/$(PLUGIN_NAME)/phpcs.xml Plugins/$(PLUGIN_NAME) --colors'
	@echo ""
	@echo "Lint check completed!"

# Run PHP CS Fixer to automatically fix code style
format: check-docker upd
	@echo "Running PHP CS Fixer..."
	@echo ""
	@docker compose exec $(CONTAINER) sh -c 'mkdir -p /tmp/fs-devtools && cd /tmp/fs-devtools && if [ ! -f vendor/bin/php-cs-fixer ]; then php84 /usr/local/bin/composer require --dev friendsofphp/php-cs-fixer --no-interaction; fi'
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html/Plugins/$(PLUGIN_NAME) && php84 /tmp/fs-devtools/vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --verbose'
	@echo ""
	@echo "Code formatting completed!"

# Run unit and integration tests inside the container
test: check-docker upd
	@echo "Running tests..."
	@echo ""
	@docker compose exec $(CONTAINER) sh -c 'mkdir -p /tmp/fs-devtools && cd /tmp/fs-devtools && if [ ! -f vendor/bin/phpunit ]; then php84 /usr/local/bin/composer require --dev phpunit/phpunit --no-interaction; fi'
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html && rm -rf Test/Plugins && mkdir -p Test/Plugins && cp -r Plugins/$(PLUGIN_NAME)/Test/main/* Test/Plugins/ 2>/dev/null || true && cp Plugins/$(PLUGIN_NAME)/Test/bootstrap.php Test/bootstrap.php 2>/dev/null || true && cp Plugins/$(PLUGIN_NAME)/Test/install-plugins.php Test/install-plugins.php 2>/dev/null || true'
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html && test -f Test/Plugins/install-plugins.txt || (echo "Error: No tests found in Test/main/" && exit 1)'
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html && php84 Test/install-plugins.php'
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html && test -f phpunit-plugins.xml || echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?><phpunit bootstrap=\"Test/bootstrap.php\" colors=\"true\"><testsuites><testsuite name=\"PluginTests\"><directory>Test/Plugins</directory></testsuite></testsuites></phpunit>" > phpunit-plugins.xml'
	@echo "Running PHPUnit..."
	@echo ""
	@docker compose exec $(CONTAINER) sh -c 'cd /var/www/html && MC_REQUIRE_HTTP=1 php84 /tmp/fs-devtools/vendor/bin/phpunit --fail-on-empty-test-suite -c phpunit-plugins.xml'
	@echo ""
	@echo "Tests completed!"

# Run the Playwright browser suite against the running Docker environment
test-e2e: check-docker upd
	@echo "Running Playwright end-to-end tests..."
	@cd Test/e2e && if [ ! -d node_modules ]; then npm install --no-audit --no-fund; fi
	@cd Test/e2e && npx playwright test
	@echo "End-to-end tests completed!"

# View logs
logs:
	docker compose logs -f --tail=200

# Show container status
ps:
	docker compose ps

# Fresh start (clean and start)
fresh: clean upd

# Display help with available commands
help:
	@echo ""
	@echo "Usage: make <command>"
	@echo ""
	@echo "Docker management:"
	@echo "  up                - Start containers in interactive mode"
	@echo "  upd               - Start containers in background mode (detached)"
	@echo "  down              - Stop and remove containers"
	@echo "  build             - Build or rebuild containers"
	@echo "  pull              - Pull the latest images from the registry"
	@echo "  clean             - Stop containers and remove volumes"
	@echo "  fresh             - Clean volumes and start again (fresh DB)"
	@echo "  shell             - Open a shell inside the facturascripts container"
	@echo "  logs              - Tail container logs"
	@echo "  ps                - Show container status"
	@echo ""
	@echo "Code quality:"
	@echo "  lint              - Run PHP CodeSniffer to check code style"
	@echo "  format            - Run PHP CS Fixer to automatically fix code style"
	@echo ""
	@echo "Testing:"
	@echo "  test              - Run the PHPUnit suite inside the container"
	@echo "  test-e2e          - Run the Playwright browser suite"
	@echo ""
	@echo "Plugin management:"
	@echo "  enable-plugin     - Enable the plugin in FacturaScripts"
	@echo "  deploy            - Redeploy plugins and rebuild Dinamic classes"
	@echo ""
	@echo "Packaging:"
	@echo "  package           - Generate dist/MultiCompany-VERSION.zip"
	@echo "                      Usage: make package VERSION=1.2"
	@echo ""
	@echo "Other:"
	@echo "  help              - Show this help message"
	@echo ""

.DEFAULT_GOAL := help
