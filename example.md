# Example code for using the AddressPerfect German Streets API to autocomplete street names based on a query.


```python
import http.client

conn = http.client.HTTPSConnection("addressperfect-german-streets.p.rapidapi.com")

headers = {
    'x-rapidapi-key': "<YOUR_RAPIDAPI_KEY>",
    'x-rapidapi-host': "addressperfect-german-streets.p.rapidapi.com",
    'Content-Type': "application/json"
}

conn.request("GET", "/autocomplete?query=Elisabeth", headers=headers)

res = conn.getresponse()
data = res.read()

print(data.decode("utf-8"))
```
