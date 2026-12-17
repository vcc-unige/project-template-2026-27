# TODO

- [ ] Make Moodle accessible at `moodle.vcc.local`, Grafana at `mon.vcc.local`, and Authelia at `auth.vcc.local`.
- [ ] Create a custom Authelia image that waits for required services and supports multiple replicas.
- [ ] Create a custom Grafana image that waits for required services and supports multiple replicas.
- [ ] Create custom Moodle images based on the example provided in [moodle-compose/](moodle-compose/), adding dependency checks and support for multiple replicas. All startup logic must be handled in entrypoint scripts rather than in the Compose command field.
- [ ] Configure a PostgreSQL service with one replica, a separate user and database for Moodle, Authelia, and Grafana, and a dedicated user for scraping PostgreSQL metrics.
- [ ] Configure the Authelia service with two replicas.
- [ ] Configure Moodle with two replicas and authentication through Authelia.
- [ ] Add health checks for services running more than one replica.
- [ ] Collect Traefik metrics.
- [ ] Collect PostgreSQL metrics.
- [ ] Collect Redis metrics.
- [ ] Collect Moodle metrics.
- [ ] Create meaningful Grafana dashboards. Do NOT import ready-made dashboards from the Internet. Include at least one example that correlates metrics with logs.
- [ ] Configure at least one Grafana alert rule based on a collected metric, such as a high HTTP error ratio, and link it to the corresponding dashboard panel. Explain the chosen threshold and duration, and demonstrate the alert firing and returning to normal.
- [ ] Make the dashboards available automatically when Grafana starts.
- [ ] Encrypt passwords with Ansible Vault.
