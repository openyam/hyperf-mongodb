package main

import (
	"context"
	"log"

	"github.com/hyperf/gotask/v2/pkg/gotask"
	"github.com/hyperf/gotask/v2/pkg/mongo_client"
	"go.mongodb.org/mongo-driver/mongo"
	"go.mongodb.org/mongo-driver/mongo/options"
)

func main() {
	config := mongo_client.LoadConfig()
	ctx, cancel := context.WithTimeout(context.Background(), config.ConnectTimeout)
	defer cancel()

	client, err := mongo.Connect(ctx, options.Client().ApplyURI(config.Uri))
	if err != nil {
		log.Fatal(err)
	}
	defer func() {
		if err := client.Disconnect(context.Background()); err != nil {
			log.Print(err)
		}
	}()

	if err := gotask.Register(mongo_client.NewMongoProxyWithTimeout(client, config.ReadWriteTimeout)); err != nil {
		log.Fatal(err)
	}
	if err := gotask.Run(); err != nil {
		log.Fatal(err)
	}
}
