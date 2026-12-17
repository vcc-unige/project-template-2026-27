# Developing the VCC project

Prepare the environment as described in [README.md](README.md) before following this guide. Edit project files in VS Code on your host; run `make` commands from `/vagrant` on the control node.


## Contents

- [Workspace folders and paths](#workspace-folders-and-paths)
- [Adding Docker images](#adding-docker-images)
  - [One image or multiple build targets](#one-image-or-multiple-build-targets)
- [Adding Swarm services](#adding-swarm-services)
- [Adding persistent data directories](#adding-persistent-data-directories)
  - [Data directory ownership and permissions](#data-directory-ownership-and-permissions)
- [Adding service configuration files](#adding-service-configuration-files)
- [Customizing service settings with Jinja](#customizing-service-settings-with-jinja)
- [Encrypting sensitive values with Ansible Vault](#encrypting-sensitive-values-with-ansible-vault)
  - [Encrypt a value](#encrypt-a-value)
  - [Use the encrypted variable](#use-the-encrypted-variable)
  - [Run deployment commands with Vault](#run-deployment-commands-with-vault)

## Workspace folders and paths

Open `project.code-workspace` in VS Code (**File → Open Workspace from File**). It provides named shortcuts to the main project directories. These are additional views of the existing directories: editing a file through a shortcut edits the same file shown under **VCC Project**.

All project paths below are relative to the project root. On the control node, the project root is `/vagrant`; for example, `group_vars/all/images.yml` is `/vagrant/group_vars/all/images.yml`.

| Workspace folder | Real directory from the project root | Directory on the control node |
| --- | --- | --- |
| VCC Project | `.` | `/vagrant` |
| Configs | `group_vars/all/` | `/vagrant/group_vars/all/` |
| Docker Images | `roles/docker-images/files/images/` | `/vagrant/roles/docker-images/files/images/` |
| Compose files | `roles/swarm-services/templates/` | `/vagrant/roles/swarm-services/templates/` |
| Service config files | `roles/swarm-services/templates/configs/` | `/vagrant/roles/swarm-services/templates/configs/` |

## Adding Docker images

1. In **Docker Images**, create a directory for the image, for example `myapp`.
2. Add a `Dockerfile` and all files required by the build. This directory is the build context; paths used by `COPY` and `ADD` refer to this context.
3. Open **Configs → images.yml** and add the directory name to `docker_build_images`.

For example, add the following entries to the existing lists and mappings; do not replace the other images:

```yaml
docker_build_images:
  - myapp

docker_build_args:
  myapp:
    VERSION: "1.0"
```

Build arguments are optional. Declare them with `ARG` in the Dockerfile and set their values under the image name in `docker_build_args`.

Dockerfiles and other files in the build context **are copied without Jinja templating**. Use Docker build arguments for build-time customization. The Ansible variables in `images.yml` are still processed by Ansible.

Run `make images` from `/vagrant` on the control node to build the configured images and push them to the private registry when enabled. Images use the `latest` tag. With the default private registry, reference the image in a Compose file as:

```yaml
image: "{{ registry_address }}/myapp:latest"
```

Building an image does not add a service to the stack: also define the service in a Compose file. To build images and deploy the stack together, use `make deploy`.

### One image or multiple build targets

The simple entry in the supplied configuration:

```yaml
docker_build_images:
  - example
```

builds an image named `example:latest` using the `Dockerfile` in **Docker Images → example**. No target is selected explicitly, so Docker uses the Dockerfile's final stage. This shorthand is equivalent to:

```yaml
docker_build_images:
  - name: example
    context: example
```

A multi-stage Dockerfile contains several stages, introduced by `FROM` instructions. Named stages use `FROM ... AS <stage-name>`. The longer entry format lets you build different images from named stages in the same Dockerfile:

```yaml
docker_build_images:
  - name: example1
    context: example
    target: example-target1
  - name: example2
    context: example
    target: example-target2
```

| Field | Meaning |
| --- | --- |
| `name` | Name of the output image (`example1` or `example2`). |
| `context` | Directory under **Docker Images** containing the Dockerfile and build artifacts (`example` for both builds). |
| `target` | Named Dockerfile stage to use as the output of this build. |

For example, replace the Dockerfile in **Docker Images → example** with:

```dockerfile
ARG VERSION=8.4-apache-trixie
FROM php:${VERSION} AS base
COPY index.php /var/www/html/index.php

FROM base AS example-target1
ENV APP_VARIANT=first

FROM base AS example-target2
ENV APP_VARIANT=second
```

Both images share the `base` stage and application files, but each selects a different final stage and sets a different environment value. Building `example1` selects `example-target1`; building `example2` selects `example-target2`. With the private registry enabled, the outputs are `{{ registry_address }}/example1:latest` and `{{ registry_address }}/example2:latest`.

The supplied Dockerfile has only one stage: uncommenting the target entries alone will not work. First add the named stages to the Dockerfile. If you also keep the simple `- example` entry, it builds a third image from the final stage (`example-target2` in this illustration).

Build arguments are keyed by **output image name**, so configure each build separately:

```yaml
docker_build_args:
  example1:
    VERSION: "8.4-apache-trixie"
  example2:
    VERSION: "8.4-apache-trixie"
```

## Adding Swarm services

1. In **Compose files**, create a `.yml` file, for example `myapp-compose.yml`. Define the services using Compose syntax supported by Docker Swarm stack deployment.
2. Open **Configs → swarm.yml** and append the filename to `stack_file_names`:

```yaml
stack_file_names:
  - docker-compose.yml
  - traefik-compose.yml
  - wordpress-compose.yml
  - monitoring-compose.yml
  - myapp-compose.yml
```

All listed Compose files are rendered with Jinja and combined into the same `vcc` stack, in list order. They do not create separate stacks. Use distinct service names unless you intentionally want to override a definition from an earlier file. Rendered Compose files are written to `/opt/<filename>` on the first target node before deployment.

Swarm deploys the images referenced by the services; it does not build Dockerfiles from a Compose `build:` section. Register custom images in **Configs → images.yml** as described above.

## Adding persistent data directories

For a service that stores persistent data, add a directory name to `stack_data_directories` in **Configs → swarm.yml**. For example, append `myapp` to the existing list:

```yaml
stack_data_directories:
  - myapp
```

The framework creates `{{ data_dir }}/myapp` on the shared NFS storage, mounted at the same path on the Swarm nodes. `data_dir` defaults to `/data` and is configured in **Configs → config.yml**. With the default value, the directory is `/data/myapp`.

Bind-mount this directory at the path where your application writes its data:

```yaml
services:
  myapp:
    image: "{{ registry_address }}/myapp:latest"
    volumes:
      - "{{ data_dir }}/myapp:/var/lib/myapp"
```

Choose the container destination according to the image documentation. Adding a directory to `stack_data_directories` does not automatically mount it into a container.

### Data directory ownership and permissions

In **Configs → swarm.yml**, use `stack_dir_permissions` to configure each data directory's owner, group, and mode:

```yaml
stack_dir_permissions:
  myapp:
    owner: "1000"
    group: "1000"
    mode: "0750"
```

The key must match an entry in `stack_data_directories`. Use the UID and GID expected by the process inside the container so that it can write to the mounted directory. Keep numeric IDs and modes quoted. Unspecified values default to owner `root`, group `root`, and mode `0755`. These settings apply to the data directory itself, without recursively changing existing contents. They do not control directories under `{{ data_dir }}/configs`.

## Adding service configuration files

1. In **Service config files**, create a directory, for example `myapp`. Add the application's configuration files; nested directories are supported.
2. Append `myapp` to `stack_config_directories` in **Configs → swarm.yml**:

```yaml
stack_config_directories:
  - myapp
```

The framework renders the files with Jinja and writes them to `{{ data_dir }}/configs/myapp/`, preserving their relative paths. With the default `data_dir`, this is `/data/configs/myapp/` on shared NFS storage. A directory must be listed to have its configuration files processed.

3. Bind-mount the rendered configuration into the service, for example:

```yaml
volumes:
  - "{{ data_dir }}/configs/myapp:/etc/myapp:ro"
```

Use the path expected by the application. The `:ro` suffix makes the mount read-only inside the container. These are files on shared storage exposed through bind mounts, rather than Docker Swarm `configs` objects.

## Customizing service settings with Jinja

Define service-specific Ansible variables in **Configs → services configs.yml**. The filename contains a space. For example:

```yaml
myapp_log_level: "info"
myapp_replicas: 2
```

Reference these variables in Compose files:

```yaml
deploy:
  replicas: {{ myapp_replicas }}
```

Or in service configuration files:

```yaml
log_level: "{{ myapp_log_level }}"
```

Both Compose files and service configuration files support Jinja expressions, conditionals, and loops. Rendering happens on the control node before deployment; applications receive the resulting files. The template source files do not need a `.j2` extension. Ensure any literal `{{ ... }}` syntax required by an application is escaped for Jinja, for example with a `{% raw %}...{% endraw %}` block.

## Encrypting sensitive values with Ansible Vault

The framework selects development or production settings through `production_mode` in **Configs → config.yml**:

```yaml
production_mode: false
```

Sensitive settings can follow the existing pattern in **Configs → services configs.yml** and **Configs → keepalived.yml**:

```yaml
myapp_password: "{{ vaulted_myapp_password if production_mode else 'dev-password' }}"
```

With `production_mode: false`, the application receives the development value. The encrypted branch is not evaluated, so this setting does not require the Vault password. With `production_mode: true`, Ansible uses `vaulted_myapp_password` and needs the Vault password to decrypt it.

Use this pattern for each setting that should switch between a development value and an encrypted production value. Setting `production_mode: true` does not automatically encrypt passwords or replace other plaintext secrets.

### Encrypt a value

On the control node, from `/vagrant`, activate the Python environment created by `make python-setup`:

```bash
. /home/vagrant/.venv/bin/activate
```

If you customized `VENV_PATH`, use that environment instead. To encrypt the production value as `vaulted_myapp_password`, run:

```bash
ansible-vault encrypt_string --ask-vault-pass --stdin-name vaulted_myapp_password
```

Choose and confirm a Vault password when prompted. This password protects the encrypted values; it is separate from the application password you are encrypting. Use the same Vault password for the project's encrypted values.

At the plaintext input prompt, type the application password **without pressing Enter**, then press **Ctrl+D twice** to finish input without adding a newline. This input may be visible in the terminal, but is not part of the shell command history.

Copy the complete YAML block printed by the command into **Configs → services configs.yml**, as `vaulted_myapp_password`, alongside the conditional `myapp_password` entry above. Keep the `!vault |` tag, header, encrypted content, and indentation unchanged. The output has this structure (the placeholder below is not valid ciphertext):

```yaml
vaulted_myapp_password: !vault |
  $ANSIBLE_VAULT;1.1;AES256
  <encrypted content generated by ansible-vault>
```

### Use the encrypted variable

Reference the public variable `myapp_password` in Compose files and service configuration templates. It selects the appropriate value for the current mode:

```yaml
password: "{{ myapp_password }}"
```

In production mode, Ansible decrypts the selected Vault value when needed during templating. Vault protects the value in the source variables file; the rendered service configuration contains the decrypted value.

### Run deployment commands with Vault

To use the encrypted production values, set `production_mode: true` in **Configs → config.yml**, then enable the Makefile's Vault password prompt with `USEVAULT=1`:

```bash
make deploy USEVAULT=1
```

`production_mode` selects the values; `USEVAULT=1` supplies the password prompt. These are separate settings: `USEVAULT=1` alone does not enable production mode. Enter the password used to encrypt the values. The same option is supported by `setup-all` (including plain `make`), `infra`, `registry`, `images`, `services`, `update`, and `undeploy`:

```bash
make USEVAULT=1
make services USEVAULT=1
```

For configuration updates, use:

```bash
make update USEVAULT=1
```

With `production_mode: false`, use the normal commands without `USEVAULT=1`, provided no other settings directly require encrypted values.

To change an encrypted value, run `encrypt_string` again and replace its YAML block. Keep the Vault password outside the repository.