# [Virtualization and Cloud Computing](https://corsi.unige.it/en/off.f/2026/ins/94640 (VCC)) Project framework

This framework provides a virtual machine environment and Ansible automation for building Docker images and deploying services on Docker Swarm.

## Prepare the environment

### On your host machine

1. Open the project directory in VS Code. Optionally, open `project.code-workspace` to use the directory shortcuts described in [DEVELOPMENT.md](DEVELOPMENT.md#workspace-folders-and-paths).
2. Adjust `Vagrantfile` for your environment:
   - `provider`: virtualization backend (`virtualbox`, `vmware_desktop`, or `libvirt`).
   - `KEY_FILE_PATH`: path to your public SSH key, which will be copied to the VMs.
   - `RAM_SIZE` and `CPU_COUNT`: resources allocated to each worker VM.
   - `CONTROL_RAM_SIZE` and `CONTROL_CPU_COUNT`: resources allocated to the control VM.
3. Start the VMs from a terminal in the project directory:

   ```bash
   vagrant up
   ```

4. Save an initial snapshot of each VM, if supported by your provider:

   ```bash
   vagrant snapshot save control clean
   vagrant snapshot save node1 clean
   vagrant snapshot save node2 clean
   ```

   These snapshots preserve the state immediately after Vagrant provisioning, before Ansible setup. To restore a VM, use `vagrant snapshot restore <node> clean`, replacing `<node>` with its Vagrant name.

5. Connect to the control node:

   ```bash
   vagrant ssh control
   ```

### Inside the control node

Enter the project directory:

```bash
cd /vagrant
```

`/vagrant` maps your host's project directory into the Linux VM. Files edited in VS Code on your host are available here, and changes made here are reflected on your host.

Install Ansible and its dependencies, then configure the infrastructure and deploy the private registry:

```bash
make python-setup
make infra
make registry
```

Run these commands in this order. `make python-setup` prepares the Python environment and Ansible collections; `make infra` configures the infrastructure, including NFS and Docker Swarm; `make registry` deploys the `registry` stack.

The environment is now ready for development. Follow [DEVELOPMENT.md](DEVELOPMENT.md) to add Docker images, Swarm services, persistent directories, and configuration files. When ready, run:

```bash
make deploy
```

This builds the configured images and deploys the application stack, named `vcc`.

**Before deploying, check the data reset settings in Configs → swarm.yml.** The supplied configuration deletes and recreates application data during full deployments.

## Available commands

Run all `make` commands from `/vagrant` on the control node.

| Command | Purpose |
| --- | --- |
| `make python-setup` | Install the Python environment, Ansible dependencies, and collections. Run this first. |
| `make ping` | Verify that Ansible can reach the inventory hosts. |
| `make infra` | Configure infrastructure without running deployment roles. |
| `make registry` | Deploy the private Docker registry. |
| `make images` | Rebuild configured images and push them to the private registry when enabled. |
| `make deploy` | Rebuild images and perform a full deployment of the `vcc` stack. |
| `make services` | Perform a full deployment of the `vcc` stack without rebuilding images. |
| `make update` | Render configuration and Compose files and apply stack changes, skipping full data directory preparation. |
| `make undeploy` | Remove the `vcc` stack; retain the registry stack, images, VMs, and stored files. |
| `make setup-all` or `make` | Execute the complete playbook, including infrastructure and deployment. |

From your **host machine**, use:

| Command | Purpose |
| --- | --- |
| `vagrant ssh control` | Connect to the control node. |
| `vagrant ssh node1` | Connect to the first Swarm node (a manager by default). |
| `vagrant ssh node2` | Connect to the second Swarm node. |
| `vagrant halt` | Stop the VMs. |
| `vagrant up` | Start the VMs. |
| `vagrant destroy -f` | Delete the VMs. |

## Inspecting stacks and viewing logs

Connect to a Swarm manager from your host (`vagrant ssh node1` by default), then run:

```bash
# List deployed stacks
docker stack ls

# List services and replica counts
docker stack services vcc

# Inspect tasks and their status
docker stack ps vcc

# Show full error messages for failed tasks
docker stack ps vcc --no-trunc

# View recent logs for a service
docker service logs --tail 100 vcc_<service>

# Follow logs in real time
docker service logs --follow --tail 100 vcc_<service>
```

Replace `<service>` with a service name from `docker stack services vcc`. Replace `vcc` with `registry` to inspect the registry stack.

To restart a service after changing a bind-mounted configuration file, run:

```bash
docker service update --force vcc_<service>
```

## Accessing the project websites

On your **host machine**, add the hostnames used by your services to your hosts file, pointing them to the project's virtual IP address (`192.168.255.100` by default). Use the hostnames configured in your Compose files and service settings.

The hosts file is `/etc/hosts` on Linux and macOS, or `C:\Windows\System32\drivers\etc\hosts` on Windows. These entries must be on the host where your browser runs; entries inside the VMs do not configure your host's name resolution.

For troubleshooting, see [TROUBLESHOOTING.md](TROUBLESHOOTING.md).

## License

Copyright (C) 2026 Enrico Russo and Giacomo Longo.

This framework is licensed under the GNU Affero General Public License
version 3.0. See [LICENSE](LICENSE) for the full license text.