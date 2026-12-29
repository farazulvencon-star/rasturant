/system script add name=table-wifi-sync policy=ftp,read,write,test source={
  :if ([:len [/system script job find where script="table-wifi-sync"]] > 1) do={ :error "previous run is still active" }
  :local wifiUrl "{{SITE_URL}}/api/v1/wifi-portal/router"
  :local wifiHeader "X-Router-Key: {{ROUTER_KEY}}"
  :local wifiReply [/tool fetch url=($wifiUrl . "\3Fslots={{SLOT_COUNT}}") http-header-field=$wifiHeader output=user as-value]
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
          /ip hotspot user add profile=guest-user name=$wifiName password=[:tostr ($wifiFields->3)] mac-address=[:tostr ($wifiFields->4)] limit-uptime=[:totime ($wifiFields->5)] comment="table-wifi"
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
