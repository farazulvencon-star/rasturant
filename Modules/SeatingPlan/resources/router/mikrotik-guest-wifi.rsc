# Timed guest Wi-Fi for table QR codes (MikroTik RouterOS 7)
# Make a backup first:  /system backup save name=before-guest-wifi
# Import once:          /import file-name=mikrotik-guest-wifi.rsc
# Then add the open guest SSID interface to the bridge "bridge-guest".
# This file contains a secret key. Do not share it.

/interface bridge add name=bridge-guest comment="table-wifi"
/ip address add address=10.77.0.1/22 interface=bridge-guest comment="table-wifi"
/ip pool add name=guest-pool ranges=10.77.0.10-10.77.3.250
/ip dhcp-server add name=guest-dhcp interface=bridge-guest address-pool=guest-pool lease-time=30m disabled=no
/ip dhcp-server network add address=10.77.0.0/22 gateway=10.77.0.1 dns-server=1.1.1.1,8.8.8.8 comment="table-wifi"

# Internet for guests, but no access to the restaurant's own network or the router's management.
/ip firewall nat add chain=srcnat src-address=10.77.0.0/22 action=masquerade comment="table-wifi"
/ip firewall address-list add list=table-wifi-private address=10.0.0.0/8
/ip firewall address-list add list=table-wifi-private address=172.16.0.0/12
/ip firewall address-list add list=table-wifi-private address=192.168.0.0/16
/ip firewall filter add chain=forward src-address=10.77.0.0/22 dst-address-list=table-wifi-private action=drop comment="table-wifi: protect POS network"
/ip firewall filter add chain=input src-address=10.77.0.0/22 protocol=tcp dst-port=21,22,23,8291,8728,8729 action=drop comment="table-wifi: protect router"

/ip hotspot profile add name=guest-profile hotspot-address=10.77.0.1 login-by=http-pap
/ip hotspot user profile add name=guest-user shared-users=3 add-mac-cookie=no keepalive-timeout=5m
/ip hotspot add name=guest-hotspot interface=bridge-guest profile=guest-profile address-pool=none disabled=no

# The restaurant page must open before the guest has internet access.
/ip hotspot walled-garden ip add server=guest-hotspot dst-host={{SITE_HOST}} action=accept comment="table-wifi"

:local pageDir [/ip hotspot profile get guest-profile html-directory]
/tool fetch url="{{SITE_URL}}/api/v1/wifi-portal/router/login.html" dst-path=("$pageDir/login.html")

/system script add name=table-wifi-sync policy=ftp,read,write,test source={
  :if ([:len [/system script job find where script="table-wifi-sync"]] > 1) do={ :error "previous run is still active" }
  :local wifiUrl "{{SITE_URL}}/api/v1/wifi-portal/router"
  :local wifiHeader "X-Router-Key: {{ROUTER_KEY}}"
  :local wifiReply [/tool fetch url=$wifiUrl http-header-field=$wifiHeader output=user as-value]
  :local wifiData ($wifiReply->"data")
  :local wifiAdded ""
  :local wifiRemoved ""
  :local wifiPos 0
  :while ($wifiPos < [:len $wifiData]) do={
    :local wifiEnd [:find $wifiData "\n" $wifiPos]
    :if ([:typeof $wifiEnd] != "num") do={ :set wifiEnd [:len $wifiData] }
    :local wifiFields [:toarray [:pick $wifiData $wifiPos $wifiEnd]]
    :set wifiPos ($wifiEnd + 1)
    :local wifiAction [:tostr ($wifiFields->0)]
    :local wifiId [:tostr ($wifiFields->1)]
    :local wifiName [:tostr ($wifiFields->2)]
    :if ($wifiAction = "add") do={
      :do {
        :if ([:len [/ip hotspot user find where name=$wifiName]] = 0) do={
          /ip hotspot user add server=guest-hotspot profile=guest-user name=$wifiName password=[:tostr ($wifiFields->3)] mac-address=[:tostr ($wifiFields->4)] limit-uptime=[:totime ($wifiFields->5)] comment="table-wifi"
        }
        :set wifiAdded ($wifiAdded . $wifiId . "-")
      } on-error={ :log warning ("table-wifi: could not add " . $wifiName) }
    }
    :if ($wifiAction = "remove") do={
      :do {
        /ip hotspot active remove [/ip hotspot active find where user=$wifiName]
        /ip hotspot user remove [/ip hotspot user find where name=$wifiName]
        :set wifiRemoved ($wifiRemoved . $wifiId . "-")
      } on-error={ :log warning ("table-wifi: could not remove " . $wifiName) }
    }
  }
  :if (([:len $wifiAdded] + [:len $wifiRemoved]) > 0) do={
    /tool fetch url=$wifiUrl http-method=post http-header-field=$wifiHeader http-data=("added=" . $wifiAdded . "&removed=" . $wifiRemoved) output=none
  }
}
/system scheduler add name=table-wifi-sync interval=5s on-event="/system script run table-wifi-sync" policy=ftp,read,write,test comment="table-wifi"

:log info "table-wifi: setup finished"
