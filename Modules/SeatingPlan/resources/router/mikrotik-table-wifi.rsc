# Guest Wi-Fi with one QR code per table (MikroTik RouterOS 7, Wi-Fi 6 "ax" models only)
# Make a backup first:  /system backup save name=before-table-wifi
# Import:               /import file-name=mikrotik-table-wifi.rsc
# Importing again replaces any earlier guest Wi-Fi setup from this site and signs guests out.
# This file contains secret keys. Do not share it.

:if ([:len [/system package find where name="wifi-qcom"]] = 0) do={
  :error "This router cannot tell tables apart. Use a Wi-Fi 6 (ax) model with the wifi-qcom package."
}
:foreach feature in={"hotspot";"fetch";"scheduler"} do={
  :local allowed "unknown"
  :do { :set allowed [:tostr [/system device-mode get value-name=$feature]] } on-error={}
  :if (($allowed = "false") or ($allowed = "no")) do={
    :error ("Blocked by device mode: " . $feature . ". Run: /system device-mode update hotspot=yes fetch=yes scheduler=yes")
  }
}

# Remove an earlier import.
/system scheduler remove [find where name="table-wifi-sync"]
/system script remove [find where name="table-wifi-sync"]
/ip hotspot user remove [find where comment="table-wifi"]
/ip hotspot walled-garden ip remove [find where comment="table-wifi"]
/ip hotspot remove [find where name~"^t[0-9]+-" or name="guest-hotspot"]
/ip hotspot user profile remove [find where name="guest-user"]
/ip hotspot profile remove [find where name~"^table-wifi-" or name="guest-profile"]
/ip dhcp-server remove [find where name~"^table-wifi-" or name="guest-dhcp"]
/ip dhcp-server network remove [find where comment="table-wifi"]
/ip pool remove [find where name~"^table-wifi-" or name="guest-pool"]
/ip address remove [find where comment="table-wifi"]
/ip firewall filter remove [find where comment~"^table-wifi"]
/ip firewall nat remove [find where comment="table-wifi"]
/ip firewall address-list remove [find where list="table-wifi-private"]
/interface vlan remove [find where name~"^table-wifi-"]
/interface wifi remove [find where name~"^table-wifi-"]
/interface wifi configuration remove [find where name="table-wifi"]
/interface wifi security remove [find where name="table-wifi"]
/interface wifi security multi-passphrase remove [find where group="table-wifi"]
/interface wifi datapath remove [find where name="table-wifi"]
/interface bridge remove [find where name="bridge-guest"]

/interface bridge add name=bridge-guest protocol-mode=none comment="table-wifi"

# Internet for guests, but no access to the restaurant's own network or the router's management.
/ip firewall nat add chain=srcnat src-address=10.77.0.0/16 action=masquerade comment="table-wifi"
/ip firewall address-list add list=table-wifi-private address=10.0.0.0/8
/ip firewall address-list add list=table-wifi-private address=172.16.0.0/12
/ip firewall address-list add list=table-wifi-private address=192.168.0.0/16
/ip firewall filter add chain=forward src-address=10.77.0.0/16 dst-address-list=table-wifi-private action=drop comment="table-wifi: protect POS network"
/ip firewall filter add chain=input src-address=10.77.0.0/16 protocol=tcp dst-port=21,22,23,8291,8728,8729 action=drop comment="table-wifi: protect router"

/ip hotspot user profile add name=guest-user shared-users=3 add-mac-cookie=no keepalive-timeout=5m

# Each table card's password leads to its own small network. Spare ones wait for new tables.
:foreach slot in={
  {{SLOTS}}} do={
  :local n [:tostr ($slot->0)]
  :local net ("10.77." . $n)
  :local label ("table-wifi-" . $n)
  :local vlanId (1000 + ($slot->0))
  /interface vlan add name=$label interface=bridge-guest vlan-id=$vlanId comment="table-wifi"
  /ip address add address=($net . ".1/24") interface=$label comment="table-wifi"
  /ip pool add name=$label ranges=($net . ".10-" . $net . ".250")
  /ip dhcp-server add name=$label interface=$label address-pool=$label lease-time=30m disabled=no
  /ip dhcp-server network add address=($net . ".0/24") gateway=($net . ".1") dns-server=1.1.1.1,8.8.8.8 comment="table-wifi"
  /ip hotspot profile add name=$label hotspot-address=($net . ".1") login-by=http-pap
  /ip hotspot add name=[:tostr ($slot->1)] interface=$label profile=$label address-pool=none disabled=no
  /interface wifi security multi-passphrase add group=table-wifi passphrase=[:tostr ($slot->2)] vlan-id=$vlanId isolation=yes comment=$label
}

# The restaurant page must open before the guest has internet access.
/ip hotspot walled-garden ip add dst-host={{SITE_HOST}} action=accept comment="table-wifi"

:delay 3s
:local pageDir [/ip hotspot profile get table-wifi-1 html-directory]
/tool fetch url="{{SITE_URL}}/api/v1/wifi-portal/router/login.html" dst-path=("$pageDir/login.html")

# Add the guest network beside the router's own Wi-Fi on every radio.
/interface wifi security add name=table-wifi authentication-types=wpa2-psk multi-passphrase-group=table-wifi
/interface wifi datapath add name=table-wifi bridge=bridge-guest client-isolation=yes
/interface wifi configuration add name=table-wifi mode=ap ssid="{{SSID}}" security=table-wifi datapath=table-wifi
:foreach radio in=[/interface wifi find where default-name~"^wifi"] do={
  :local radioName [/interface wifi get $radio name]
  /interface wifi add name=("table-wifi-" . $radioName) master-interface=$radioName configuration=table-wifi disabled=no
}

{{SYNC}}
