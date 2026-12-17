# Troubleshooting

## VMware shared folder is no longer accessible

If `/vagrant` no longer shows the files shared with the host, check the virtual machine settings in VMware:

**Settings > Options > Shared Folders > Always enabled**

This setting may become disabled. Enable it again, then run the following commands inside the VM:

```bash
# List the shared folders available from the host
sudo vmware-hgfsclient

# Mount the vagrant shared folder
sudo vmhgfs-fuse .host:/vagrant /vagrant \
  -o allow_other,uid=$(id -u vagrant),gid=$(id -g vagrant)
```

The mount command assumes the shared folder is named `vagrant`.

## Windows line endings in VS Code

Shell scripts and configuration files should use **LF (Unix)** line endings. Windows-style **CRLF** line endings can cause errors when files are used inside Linux VMs or containers.

To change the line endings of an existing file in VS Code:

1. Open the file.
2. Click **CRLF** in the status bar at the bottom-right of the window.
3. Select **LF** from the **Select End of Line Sequence** menu.
4. Save the file.

To use LF by default for new files, add this setting to `.vscode/settings.json`:

```json
{
  "files.eol": "\n"
}
```