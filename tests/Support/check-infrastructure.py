"""Build and verify one disposable CrownFalcon project."""
import base64
import json
import os
import secrets
import shutil
import signal
import subprocess
import sys
import tempfile
from copy import deepcopy
from pathlib import Path
from typing import Mapping, Optional, Protocol, TypedDict


class Compose(Protocol):
    def __call__(self, *args: str, capture: bool = False, stdin: Optional[str] = None) -> Optional[str]: ...


class Network(TypedDict):
    name: str
    internal: bool


class MountOptions(TypedDict, total=False):
    read_only: bool


class Mount(MountOptions):
    type: str
    source: str


class ServiceOptions(TypedDict, total=False):
    environment: dict[str, str]
    ports: list[object]
    container_name: str


class Service(ServiceOptions):
    networks: dict[str, object]
    volumes: list[Mount]


class Project(TypedDict):
    name: str
    networks: dict[str, Network]
    volumes: dict[str, dict[str, str]]
    services: dict[str, Service]


def require(condition: bool, message: str) -> None:
    if not condition:
        raise RuntimeError(message)


def passed(message: str) -> None:
    print(f"[PASS] {message}", flush=True)


def source_files() -> list[Path]:
    names = subprocess.check_output(["git", "ls-files", "-z", "--cached", "--others", "--exclude-standard"])
    files = []
    for name in names.split(b"\0"):
        path = Path(os.fsdecode(name))
        if not path.is_file():
            continue
        if path.name.startswith(".env") and path.name != ".env.example":
            raise RuntimeError("Unexpected environment file")
        require(not path.is_symlink() and path.name != "auth.json", f"Unsafe source: {path}")
        require(not path.match("bootstrap/cache/*.php"), "Cached deployment configuration")
        files.append(path)
    return files


def prepare_source(root: Path) -> None:
    files = source_files()
    for path in files:
        (root / path.parent).mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, root / path)
    passed("Source copied")
    print("[RUN] Building PHP, locked dependencies and frontend assets", flush=True)
    subprocess.run(["docker", "build", "-q", "-t", "crownfalcon-test-php:step03", "docker/php"],
                   cwd=root, check=True)
    subprocess.run(["docker", "build", "-q", "-f", "tests/Support/test.Dockerfile",
                    "--output", "type=local,dest=.", "."], cwd=root, check=True)
    require(files == source_files(), "Source inventory changed during build")
    for path in files:
        require(path.read_bytes() == (root / path).read_bytes(), f"Stale source: {path}")
    passed("Dependencies installed, assets built and source verified")


def validate_storage(model: Project, project: str, root: Path) -> None:
    require(model["name"] == project and project.startswith("cf-test-"), "Unsafe project")
    networks = model["networks"]
    require(set(networks) == {"default"} and networks["default"].get("internal", False)
            and networks["default"]["name"] == project + "_default", "Unsafe network")
    mounts = {"postgres": "database", "postgres-secondary": "secondary", "redis": "cache",
              "app": "source", "tests": "source", "worker-central": "source",
              "worker-tenant": "source", "nginx": "source"}
    expected = {name: {"name": project + "_" + name} for name in mounts.values()}
    require(model["volumes"] == expected, "Unsafe volume")
    require(model["services"].keys() == mounts.keys(), "Unexpected services")
    for name, service in model["services"].items():
        require(not service.get("ports") and not service.get("container_name"), "Shared service")
        require(set(service["networks"]) == {"default"}, "Unexpected service network")
        volumes = []
        for mount in service["volumes"]:
            if mount["type"] == "volume":
                volumes.append(mount["source"])
            else:
                require(mount["type"] == "bind" and mount.get("read_only", False)
                        and Path(mount["source"]).resolve().is_relative_to(root / "docker"), "Unsafe bind")
        require(volumes == [mounts[name]], f"Wrong storage for {name}")


def validate_environment(services: dict[str, Service], env: Mapping[str, str], project: str) -> None:
    for name, prefix in [("postgres", "TEST"), ("postgres-secondary", "SECONDARY")]:
        expected = dict(POSTGRES_PASSWORD=env[prefix + "_ADMIN"], PLATFORM_DB_DATABASE="crownfalcon_test",
                        PLATFORM_DB_USERNAME="test_app", PLATFORM_DB_PASSWORD=env[prefix + "_PASSWORD"])
        require(services[name].get("environment") == expected, f"Unsafe environment for {name}")
    expected = dict(APP_ENV="testing", CF_TEST_PROJECT=project, APP_KEY=env["TEST_KEY"], APP_URL="http://localhost",
                    PLATFORM_DOMAIN="localhost", DB_CONNECTION="central", DB_HOST="postgres",
                    DB_DATABASE="crownfalcon_test", DB_USERNAME="test_app", DB_SSLMODE="disable",
                    DB_PASSWORD=env["TEST_PASSWORD"], SECONDARY_HOST="postgres-secondary",
                    TENANT_DB_PRIMARY_HOST="postgres", TENANT_DB_SECONDARY_HOST="postgres-secondary",
                    SECONDARY_PASSWORD=env["SECONDARY_PASSWORD"], REDIS_HOST="redis",
                    SESSION_DRIVER="database", CACHE_STORE="array", QUEUE_CONNECTION="redis", LOG_CHANNEL="stderr")
    for name in ["app", "tests", "worker-central", "worker-tenant"]:
        require(services[name].get("environment") == expected, f"Unsafe environment for {name}")


def validate_project(model: Project, project: str, root: Path, env: Mapping[str, str]) -> None:
    validate_storage(model, project, root)
    validate_environment(model["services"], env, project)
    for key in ["CF_TEST_PROJECT", "APP_ENV", "DB_HOST", "DB_DATABASE", "DB_PASSWORD", "PLATFORM_DOMAIN",
                "SECONDARY_HOST", "TENANT_DB_PRIMARY_HOST", "TENANT_DB_SECONDARY_HOST", "volume"]:
        unsafe = deepcopy(model)
        if key == "volume":
            unsafe["volumes"]["database"]["name"] = "development"
        else:
            environment = unsafe["services"]["app"].get("environment")
            if environment is None:
                raise RuntimeError("Missing app environment")
            environment[key] = "postgres" if key == "SECONDARY_HOST" else "unsafe"
        try:
            validate_storage(unsafe, project, root)
            validate_environment(unsafe["services"], env, project)
        except RuntimeError:
            continue
        raise RuntimeError(f"Guard accepted unsafe {key}")


def start_databases(compose: Compose, root: Path) -> None:
    compose("run", "--rm", "-T", "--no-deps", "-v", f"{root}:/source:ro",
            "--entrypoint", "bash", "tests", "-ec",
            "test ! -e artisan; cp -R /source/. .; test ! -e bootstrap/cache/config.php; "
            "tar -xf dependencies.tar; rm dependencies.tar; touch .env.testing; "
            "chmod -R a+rX .; chown -R www-data storage bootstrap/cache")
    compose("up", "-d", "--wait", "--wait-timeout", "120", "postgres", "postgres-secondary", "redis")
    ids = []
    for server in ["postgres", "postgres-secondary"]:
        identity = compose("exec", "-T", server, "psql", "-U", "postgres", "-Atc",
                           "select system_identifier from pg_control_system()", capture=True)
        if identity is None or not identity.isdigit():
            raise RuntimeError(f"Missing cluster identity for {server}")
        ids.append(identity)
        public_access = compose("exec", "-T", server, "psql", "-U", "postgres", "-Atc",
                                "SELECT datname FROM pg_database WHERE datallowconn "
                                "AND has_database_privilege('public', oid, 'CONNECT')", capture=True)
        require(public_access == "", f"Unexpected PUBLIC database access on {server}: {public_access}")
    require(ids[0] != ids[1], "Expected independent PostgreSQL clusters")
    passed("Independent PostgreSQL clusters and Redis ready")


def check_core_boot(compose: Compose) -> None:
    run = ["run", "--rm", "-T", "--no-deps", "tests"]
    compose(*run, "vendor/bin/pest", "--testsuite=Core", "--filter=CoreBootTest",
            "--fail-on-empty-test-suite", "--fail-on-skipped", "--fail-on-warning")
    # Keep generated caches in this one container, outside the shared source volume.
    compose(*run, "bash", "-ec", """
        php artisan route:list --name=platform.home --json > /tmp/platform-before.json
        export APP_CONFIG_CACHE=/tmp/core-config.php
        export APP_ROUTES_CACHE=/tmp/core-routes.php
        php artisan config:cache --no-interaction
        php artisan route:cache --no-interaction
        php artisan route:list --name=platform.home --json > /tmp/platform-after.json
        diff /tmp/platform-before.json /tmp/platform-after.json
        php plugins/islamdev/core/tests/Support/infrastructure-check.php core
    """)


def prepare_tenants(compose: Compose, root: Path) -> None:
    schema = (root / "plugins/islamdev/core/tests/Fixtures/Tenancy/records.sql").read_text()
    psql = ["psql", "-X", "-q", "-U", "postgres", "-v", "ON_ERROR_STOP=1"]
    compose("exec", "-T", "postgres", *psql, "-d", "crownfalcon_test", "-v", "role=test_app",
            "-v", "marker=Central", "-v", "editor=false", stdin=schema)
    # A valid login without its database distinguishes a missing database from a bad password.
    passwords = {"C": secrets.token_hex(24)}
    compose("exec", "-T", "postgres", *psql,
            stdin=f"CREATE ROLE cf_u_0000000000004000800000000000000c LOGIN PASSWORD '{passwords['C']}';")

    for server, marker in [("postgres", "A"), ("postgres-secondary", "B")]:
        suffix = "0000000000004000800000000000000" + marker.lower()
        role, database = "cf_u_" + suffix, "cf_t_" + suffix
        passwords[marker] = secrets.token_hex(24)
        # Pass passwords through stdin only. Neither PHP service receives operator credentials.
        setup = rf"""
            CREATE ROLE {role} LOGIN PASSWORD '{passwords[marker]}';
            CREATE DATABASE {database};
            REVOKE ALL ON DATABASE {database} FROM PUBLIC;
            GRANT CONNECT ON DATABASE {database} TO {role};
            \connect {database}
        """
        compose("exec", "-T", server, *psql, "-v", f"role={role}", "-v", f"marker={marker}",
                "-v", f"editor={str(marker == 'A').lower()}", stdin=setup + schema)
    registration = compose("exec", "-T", "app", "php", "plugins/islamdev/core/tests/Support/tenant-worker.php",
                           "register", stdin=json.dumps(passwords), capture=True)
    require(registration == "[PASS] Registered A and B", "Fixture registration failed")
    passed("Restricted tenant databases registered alongside the central control")


def check_worker_result(output: Optional[str], phase: str, *values: str) -> None:
    expected = "\n".join(f"[PASS] Same worker {phase}: {value}" for value in values)
    require(output == expected, f"Worker verification failed during {phase}")


def prepare_suite(compose: Compose, root: Path) -> None:
    start_databases(compose, root)
    check_core_boot(compose)

    run = ["run", "--rm", "-T", "--no-deps", "tests"]
    compose(*run, "php", "artisan", "core:migrate-central", "--no-interaction")
    compose(*run, "php", "artisan", "migrate:status", "--database=central", "--no-interaction")
    passed("Central migrations completed")

    check = ["exec", "-T", "app", "php", "plugins/islamdev/core/tests/Support/infrastructure-check.php"]
    start_services = ["up", "-d", "--wait", "--wait-timeout", "120"]
    compose(*start_services)
    compose(*check, "prepare")
    compose("stop", "postgres-secondary")
    compose(*check, "outage")
    compose("down")
    compose(*start_services)
    compose(*check, "recovery")
    prepare_tenants(compose, root)


def check_tenant_worker(compose: Compose) -> None:
    worker = ["exec", "-T", "app", "php", "plugins/islamdev/core/tests/Support/tenant-worker.php"]
    first = compose(*worker, "first", capture=True)
    check_worker_result(first, "first", "A Atlas")
    print(first, flush=True)
    compose("stop", "postgres-secondary")
    outage = compose(*worker, "outage", capture=True)
    check_worker_result(outage, "outage", "unavailable", "A Atlas")
    print(outage, flush=True)
    compose("up", "-d", "--wait", "--wait-timeout", "120", "postgres-secondary")
    retry = compose(*worker, "retry", capture=True)
    check_worker_result(retry, "retry", "B Atlas")
    print(retry, flush=True)
    passed("One worker read A, failed B without fallback, reread A and retried B")


def run_suite(compose: Compose, operators: Mapping[str, str]) -> None:
    run = ["run", "--rm", "-T", "--no-deps", "tests"]
    print("[RUN] Isolated tenant provisioning checks", flush=True)
    result = compose(*run, "env", "SESSION_DRIVER=array", "php", "-d", "zend.exception_ignore_args=1",
                     "plugins/islamdev/core/tests/Support/provisioning-check.php",
                     stdin=json.dumps(operators), capture=True)
    require(result == "Provisioning checks passed", "Provisioning verification did not finish")
    passed("Both placements, pgvector, restricted access, collisions and cleanup")
    print("[RUN] Focused tenant rules, registration, connection and provisioning checks", flush=True)
    compose(*run, "vendor/bin/pest", "--testsuite=Core", "--filter=TenantRulesTest|TenantRegistryTest|TenantConnectionsTest|TenantProvisionerTest",
            "--compact", "--fail-on-empty-test-suite", "--fail-on-skipped", "--fail-on-warning")
    print("[RUN] Serial Pest suite", flush=True)
    compose(*run)
    passed("All suites completed without skips or warnings")


def main(root: Path) -> None:
    project = "cf-test-" + secrets.token_hex(10)
    print("[RUN]", project, flush=True)
    env = os.environ.copy()
    env["TEST_KEY"] = "base64:" + base64.b64encode(secrets.token_bytes(32)).decode()
    for key in ["TEST_PASSWORD", "TEST_ADMIN", "SECONDARY_PASSWORD", "SECONDARY_ADMIN"]:
        env[key] = secrets.token_hex(24)

    def compose(*args: str, capture: bool = False, stdin: Optional[str] = None) -> Optional[str]:
        command = ["docker", "compose", "--progress", "quiet", "--env-file", "/dev/null",
                   "-p", project, "-f", "docker-compose.testing.yaml", *args]
        result = subprocess.run(command, cwd=root, env=env, check=True, text=True, input=stdin,
                                stdout=subprocess.PIPE if capture else None)
        if capture:
            return result.stdout.strip()
        return None

    prepare_source(root)
    config = compose("--profile", "suite", "config", "--format", "json", capture=True)
    if config is None:
        raise RuntimeError("Missing Compose configuration")
    validate_project(json.loads(config), project, root, env)
    existing = subprocess.check_output(["docker", "volume", "ls", "-q", "--filter", f"name=^{project}_"])
    require(not existing, "Refusing existing project storage")
    passed("Compose configuration verified and unsafe targets rejected")
    try:
        prepare_suite(compose, root)
        check_tenant_worker(compose)
        run_suite(compose, {"primary": env["TEST_ADMIN"], "secondary": env["SECONDARY_ADMIN"]})
    finally:
        compose("down", "--volumes")
        passed("Disposable services, network and volumes removed")


if __name__ == "__main__":
    signal.signal(signal.SIGTERM, signal.default_int_handler)
    try:
        with tempfile.TemporaryDirectory(prefix="cf-test-") as directory:
            main(Path(directory).resolve())
    except (OSError, RuntimeError, subprocess.CalledProcessError, KeyboardInterrupt) as error:
        sys.exit(f"[FAIL] {error}")
