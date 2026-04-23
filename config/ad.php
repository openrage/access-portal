<?php
return [
  // Recommended: LDAPS if your DCs support it
  "ldap_url" => "ldap://kcc-dc01.ad.kansascrossingcasino.com:389",
  "starttls" => false,

  // Your AD base DN
  "base_dn" => "OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com",

  // UPN suffix used for binding (e.g., user@domain.local)
  "upn_suffix" => "ad.kansascrossingcasino.com",

  // Optional service account (recommended for group lookup)
  // If you don’t want a service account, we can query using the user bind instead.
  "service_bind_dn" => "CN=KCC Portal Service,OU=Service Accounts,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com",
  "service_bind_password" => "SuperNo1knowsit",

  // Map AD groups to portal roles
  "role_groups" => [
    "admin"   => "CN=WebAdmins,OU=Groups,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com",
    "hr"      => "CN=WebHRUsers,OU=Groups,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com",
    "reports" => "CN=WebMktUsers,OU=Groups,OU=KCC - Accounts,DC=ad,DC=kansascrossingcasino,DC=com",
  ],
];
